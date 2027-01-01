<?php

namespace App\Modules\Workflows;

use App\Models\User;
use App\Modules\Billing\StaffNotice;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\Lead;
use App\Modules\Identity\Permission;
use App\Modules\Messaging\Gate;
use App\Modules\Messaging\Hours;
use App\Modules\Messaging\Models\Outbox;
use App\Modules\Messaging\Models\WhatsAppTemplate;
use App\Modules\Messaging\SendMessage;
use App\Modules\Messaging\Words;
use App\Modules\Workflows\Models\Run;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/** Does one step, or says what it would do. The test and the real run use the same rules. */
final class Steps
{
    public function __construct(private Words $words, private Gate $gate) {}

    /** @param array<string, mixed> $c */
    public function holds(array $c, Lead $l): bool
    {
        $v = (string) $c['value'];
        $now = match ($c['field']) {
            'score' => (string) $l->score, 'service' => (string) $l->service_id, 'sector' => (string) $l->company?->sector_id, 'size' => (string) $l->company?->size, 'stage' => $l->stage,
            'owner' => $l->owner_id ? '1' : '0', 'market' => $l->person->may_market ? '1' : '0', 'public' => $l->company?->is_public_sector ? '1' : '0',
            'call' => $l->exists && $l->bookings()->where('bookings.status', 'booked')->where('bookings.starts_at', '>=', now())->exists() ? '1' : '0', default => '',
        };

        return match ($c['is']) {
            'min' => (int) $now >= (int) $v, 'max' => (int) $now <= (int) $v, 'no' => $now !== $v, default => $now === $v
        };
    }

    /** @param array<string, mixed> $c */
    public static function say(array $c): string
    {
        if (isset(Rules::SAID[$c['field']])) {
            return Rules::SAID[$c['field']][(int) $c['value']];
        }
        $f = Rules::fields()[$c['field']] ?? null;

        return $f ? "{$f['label']} {$f['is'][$c['is']]} ".($f['values'][$c['value']] ?? $c['value']) : '';
    }

    /**
     * What a step would do for this lead, in words. It changes nothing.
     *
     * @param  array<string, mixed>  $s
     * @return array{text: string, ok: bool, subject?: string, body?: list<string>}
     */
    public function tell(array $s, Lead $l): array
    {
        $text = $this->words->fill((string) ($s['text'] ?? ''), $l->person, $l);

        return match ($s['do']) {
            'task' => ['ok' => true, 'text' => 'A task for '.($l->owner->name ?? 'the sales team').': '.$text.'. Due '.Hours::workday(now(), (int) $s['days'])->format('l j F').'.'],
            'alert' => ['ok' => true, 'text' => ($s['who'] !== 'admins' && $l->owner ? "{$l->owner->name} gets" : 'The administrators get')." an email: {$text}."],
            'note' => ['ok' => true, 'text' => "A note on their story: {$text}"],
            'ask' => ['ok' => true, 'text' => "It stops until an administrator decides: {$text}"],
            'wait' => ['ok' => true, 'text' => 'It waits '.$s['n'].' '.['hours' => 'hours', 'days' => 'days', 'workdays' => 'working days'][$s['unit']].'.'],
            'only' => $this->holds($s, $l) ? ['ok' => true, 'text' => self::say($s).'. That is true, so it continues.'] : ['ok' => false, 'text' => self::say($s).'. That is not true, so it ends here.'],
            'assign' => ['ok' => true, 'text' => $s['who'] === 'turn' ? 'The person with the fewest open leads looks after them.' : (Rules::seller((int) $s['who'])->name ?? 'Nobody').' looks after them.'],
            'stage' => ['ok' => true, 'text' => 'The lead moves to '.Rules::STAGES[$s['stage']].', unless it is already further.'],
            'email' => $this->message($l, 'email', (string) $s['kind'], ['text' => 'They get an email.', 'subject' => $this->words->fill((string) $s['subject'], $l->person, $l), 'body' => $this->words->paragraphs((string) $s['body'], $l->person, $l)]),
            'whatsapp' => $this->message($l, 'whatsapp', 'marketing', ['text' => 'They get a WhatsApp.', 'body' => [(string) WhatsAppTemplate::query()->whereKey((int) $s['template'])->first()?->text(Words::first($l->person->name))]]),
            default => ['ok' => false, 'text' => 'We do not know this step.'],
        };
    }

    /**
     * @param  array{text: string, subject?: string, body: list<string>}  $m
     * @return array{text: string, ok: bool, subject?: string, body?: list<string>}
     */
    private function message(Lead $l, string $channel, string $kind, array $m): array
    {
        $why = $this->gate->stop($l->person, $channel, $kind);

        return ['ok' => true, ...$m, ...($why ? ['text' => 'No message goes out. '.Gate::WHY[$why].'.'] : [])];
    }

    /**
     * Does the step. Runs inside the same transaction that moves the run on, so a step is never done twice.
     *
     * @param  array<string, mixed>  $s
     * @return array{0: 'ok'|'skip', 1: string}
     */
    public function do(array $s, Run $r, Lead $l): array
    {
        $text = $this->words->fill((string) ($s['text'] ?? ''), $l->person, $l);
        $by = ['user_id' => null, 'by_name' => "Workflow: {$r->workflow->name}"];
        switch ($s['do']) {
            case 'task':
                Activity::log($l, 'task', $text, [...$by, 'due_on' => Hours::workday(now(), (int) $s['days'])->toDateString()]);

                return ['ok', "Made a task: {$text}"];
            case 'note':
                Activity::log($l, 'note', $text, $by);

                return ['ok', 'Added a note'];
            case 'alert':
                $to = $s['who'] !== 'admins' && $l->owner && $l->owner->suspended_at === null ? collect([$l->owner]) : self::admins();
                // The name stays in HQ. The email only says that something waits.
                $to->each(fn (User $u) => Mail::to($u->email)->queue((new StaffNotice("Lead {$l->reference} needs you", "/hq/leads/{$l->id}"))->afterCommit()));
                Activity::log($l, 'note', $text, $by);

                return ['ok', 'Told '.$to->pluck('name')->implode(', ')];
            case 'assign':
                if ($l->owner_id !== null) {
                    return ['skip', 'Someone already looks after them'];
                }
                $u = $s['who'] === 'turn' ? self::turn() : Rules::seller((int) $s['who']);
                if ($u === null) {
                    return ['skip', 'Nobody was free to take it'];
                }
                $l->update(['owner_id' => $u->id]);
                Activity::log($l, 'change', "Owner: {$u->name}", $by);

                return ['ok', "{$u->name} looks after them now"];
            case 'stage':
                $order = array_keys(Lead::STAGES);
                if (! $l->isOpen() || array_search($l->stage, $order, true) >= array_search($s['stage'], $order, true)) {
                    return ['skip', 'The lead was already further'];
                }
                $from = Lead::STAGES[$l->stage];
                $l->update(['stage' => $s['stage'], 'stage_at' => now()]);
                Activity::log($l, 'stage', "From {$from} to ".Lead::STAGES[$s['stage']], $by);

                return ['ok', 'Moved to '.Lead::STAGES[$s['stage']]];
            case 'email':
                return $this->send($r, $l, 'email', (string) $s['kind'], ['subject' => $this->words->fill((string) $s['subject'], $l->person, $l), 'body' => $this->words->fill((string) $s['body'], $l->person, $l), 'button' => $s['button'] ?: null, 'link' => $s['link'] ?: null]);
            case 'whatsapp':
                return $this->send($r, $l, 'whatsapp', 'marketing', ['template' => (int) $s['template']]);
        }

        return ['skip', 'Nothing to do'];
    }

    /**
     * @param  array<string, mixed>  $content
     * @return array{0: 'ok'|'skip', 1: string}
     */
    private function send(Run $r, Lead $l, string $channel, string $kind, array $content): array
    {
        if ($why = $this->gate->stop($l->person, $channel, $kind)) {
            return ['skip', 'No message. '.Gate::WHY[$why]];
        }
        $o = Outbox::create(['token' => Str::random(40), 'person_id' => $l->person_id, 'run_id' => $r->id, 'step' => $r->at, 'channel' => $channel, 'kind' => $kind, 'content' => $content]);
        SendMessage::dispatch($o->id)->afterCommit();

        return ['ok', $channel === 'email' ? "Email ready to go: {$content['subject']}" : 'WhatsApp ready to go'];
    }

    /** @return Collection<int, User> */
    public static function admins(): Collection
    {
        return User::query()->whereNull('suspended_at')->whereJsonContains('roles', 'admin')->get()->toBase();
    }

    /** The salesperson with the fewest open leads. */
    private static function turn(): ?User
    {
        $sales = User::query()->whereNull('suspended_at')->whereJsonContains('roles', 'sales')->orderBy('id')->get()->filter(fn (User $u): bool => $u->allows(Permission::LeadsEdit));
        $load = Lead::query()->open()->whereIn('owner_id', $sales->modelKeys())->selectRaw('owner_id, count(*) as n')->groupBy('owner_id')->pluck('n', 'owner_id');

        return $sales->sortBy(fn (User $u): int => (int) ($load[$u->id] ?? 0))->first();
    }
}
