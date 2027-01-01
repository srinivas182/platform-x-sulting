<?php

namespace App\Modules\Messaging;

use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\Lead;
use App\Modules\Integrations\Connection;
use App\Modules\Messaging\Models\Outbox;
use App\Modules\Messaging\Models\WhatsAppTemplate;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/** Sends one message. It asks for permission again first, because people change their mind. */
class SendMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 60;

    public int $maxExceptions = 4;

    public function __construct(public int $message) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 600, 3600];
    }

    public function handle(Gate $gate, WhatsApp $whatsapp): void
    {
        $o = Outbox::query()->with(['person.company', 'campaign'])->findOrFail($this->message);
        if ($o->status !== 'queued') {
            return;
        }
        if ($o->campaign && $o->campaign->status === 'stopped') {
            $o->update(['status' => 'skipped', 'reason' => 'The campaign was stopped']);

            return;
        }
        if (! Hours::open(now())) {
            $this->release((int) max(60, now()->diffInSeconds(Hours::next(now()))));

            return;
        }
        if ($why = $gate->stop($o->person, $o->channel, $o->kind)) {
            $o->update(['status' => 'skipped', 'reason' => Gate::WHY[$why]]);

            return;
        }
        // Only one worker can take it, so a message never goes twice.
        if (Outbox::query()->whereKey($o->id)->where('status', 'queued')->update(['status' => 'sending']) === 0) {
            return;
        }
        $o->refresh()->load(['person.company', 'campaign']);
        try {
            $o->channel === 'email' ? $this->email($o) : $this->whatsapp($o, $whatsapp);
        } catch (TransportExceptionInterface|ConnectionException|RuntimeException $e) {
            // It did not leave, so it may be tried again.
            $o->update(['status' => 'queued', 'reason' => 'We try again soon']);
            throw $e;
        }
    }

    public function failed(): void
    {
        Outbox::query()->whereKey($this->message)->whereIn('status', ['queued', 'sending'])->update(['status' => 'failed', 'reason' => 'It could not be sent after several tries']);
    }

    private function email(Outbox $o): void
    {
        if (! Connection::query()->where('provider', 'email')->where('status', 'on')->exists()) {
            throw new RuntimeException('Email is not connected.');
        }
        Mail::to((string) $o->person->email)->send(PersonMail::of($o));
        $o->update(['status' => 'sent', 'sent_at' => now(), 'reason' => null]);
    }

    private function whatsapp(Outbox $o, WhatsApp $w): void
    {
        $t = WhatsAppTemplate::query()->usable()->whereKey($o->content['template'] ?? 0)->first();
        if ($t === null) {
            $o->update(['status' => 'failed', 'reason' => 'WhatsApp no longer allows this template']);

            return;
        }
        $name = Words::first($o->person->name);
        $r = $w->send($t, (string) $o->person->phone_key, $name);
        if ($r->status() === 429 || $r->serverError()) {
            throw new RuntimeException('WhatsApp is busy.');
        }
        if (! $r->successful()) {
            $o->update(['status' => 'failed', 'reason' => 'WhatsApp refused this number or template']);

            return;
        }
        $o->update(['status' => 'sent', 'sent_at' => now(), 'reason' => null, 'external_id' => $r->json('messages.0.id')]);
        self::note($o->person_id, 'sent', "WhatsApp: {$t->text($name)}");
    }

    /** Puts a line on the person's story, next to the lead it most likely belongs to. */
    public static function note(int $person, string $kind, string $body): void
    {
        $lead = Lead::query()->where('person_id', $person)->orderByRaw("stage in ('won', 'lost')")->latest('id')->first();
        Activity::log($lead, $kind, mb_substr($body, 0, 2000), ['person_id' => $person, 'user_id' => null, 'by_name' => $kind === 'sent' ? 'System' : 'Client']);
    }
}
