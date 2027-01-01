<?php

namespace App\Modules\Api;

use App\Modules\Api\Models\Delivery;
use App\Modules\Api\Models\Hook;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Tells other systems that something happened. The message holds references and no names, addresses or amounts.
 * The other system reads the details with its own key, so it gets only what that key may see.
 */
final class Tell
{
    /** @param array<string, string|null> $data */
    public static function about(string $event, array $data): void
    {
        DB::afterCommit(fn () => rescue(function () use ($event, $data): void {
            foreach (Hook::query()->whereNull('paused_at')->whereJsonContains('events', $event)->get() as $h) {
                self::one($h, $event, $data);
            }
        }));
    }

    /** @param array<string, string|null> $data */
    public static function one(Hook $h, string $event, array $data): Delivery
    {
        $d = $h->deliveries()->create(['uid' => 'msg_'.Str::random(27), 'event' => $event, 'body' => json_encode(['type' => $event, 'timestamp' => now()->toIso8601ZuluString(), 'data' => $data], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]);
        Deliver::dispatch($d->id);

        return $d;
    }
}
