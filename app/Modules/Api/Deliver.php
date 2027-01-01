<?php

namespace App\Modules\Api;

use App\Modules\Api\Models\Delivery;
use App\Support\PublicAddress;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Sends one message, signed by the open Standard Webhooks rules. What fails is tried again for about a day and a half. */
class Deliver implements ShouldQueue
{
    use Queueable;

    /** Minutes to wait after each failed try. */
    public const array WAITS = [1, 5, 30, 120, 480, 1440];

    /** Our own table decides when to try again, so the queue tries once. */
    public int $tries = 1;

    public int $timeout = 30;

    public function __construct(public int $delivery) {}

    public function handle(): void
    {
        $lock = Cache::lock("deliver:{$this->delivery}", 60);
        if (! $lock->get()) {
            return;
        }
        try {
            $d = Delivery::query()->with('hook')->find($this->delivery);
            if ($d === null || $d->status !== 'waiting' || $d->hook->paused_at !== null || $d->next_at?->isFuture()) {
                return;
            }
            [$ok, $answer] = $this->send($d);
            $wait = self::WAITS[$d->tries] ?? null;
            $d->update(['tries' => $d->tries + 1, 'answer' => mb_substr($answer, 0, 120), ...$ok ? ['status' => 'sent', 'sent_at' => now(), 'next_at' => null] : ($wait === null ? ['status' => 'failed', 'next_at' => null] : ['next_at' => now()->addMinutes($wait)])]);
            if (! $ok && $wait === null) {
                $d->hook->update(['paused_at' => now(), 'paused_why' => 'A message failed seven times']);
            }
        } finally {
            $lock->release();
        }
    }

    /** @return array{bool, string} */
    private function send(Delivery $d): array
    {
        $host = (string) parse_url($d->hook->url, PHP_URL_HOST);
        $port = (int) (parse_url($d->hook->url, PHP_URL_PORT) ?: 443);
        // Looked up again each time, and the connection goes to exactly the address we checked.
        $ip = PublicAddress::of($host);
        if ($ip === null) {
            return [false, 'The address is not public'];
        }
        $at = (string) now()->getTimestamp();
        try {
            $r = Http::withHeaders(['webhook-id' => $d->uid, 'webhook-timestamp' => $at, 'webhook-signature' => self::sign($d->hook->secret, $d->uid, $at, $d->body), 'User-Agent' => 'Platform-Webhooks/1'])
                ->withOptions(['curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:{$ip}"]], 'proxy' => ''])
                ->withoutRedirecting()->connectTimeout(5)->timeout(15)->withBody($d->body, 'application/json')->post($d->hook->url);

            return [$r->successful(), $r->successful() ? 'Accepted' : "It answered with code {$r->status()}"];
        } catch (Throwable) {
            return [false, 'It did not answer'];
        }
    }

    public static function sign(string $secret, string $id, string $at, string $body): string
    {
        return 'v1,'.base64_encode(hash_hmac('sha256', "{$id}.{$at}.{$body}", (string) base64_decode(substr($secret, 6)), true));
    }
}
