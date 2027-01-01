<?php

namespace App\Modules\Campaigns;

use App\Models\User;
use App\Modules\Audit\Audit;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Crm\Models\Person;
use App\Modules\Integrations\Connection;
use App\Modules\Messaging\Gate;
use App\Modules\Messaging\Hours;
use App\Modules\Messaging\Models\Outbox;
use App\Modules\Messaging\SendMessage;
use App\Modules\Messaging\Words;
use App\Modules\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Takes a campaign from draft to sent. */
final class Sender
{
    public function __construct(private Settings $settings, private Audience $audience) {}

    /**
     * What still stands in the way. Empty means it can go.
     *
     * @return list<string>
     */
    public function missing(Campaign $c): array
    {
        $out = [];
        if ($c->channel === 'email') {
            if (! trim((string) $c->subject) || ! trim((string) $c->body)) {
                $out[] = 'Write a subject and a message.';
            }
            if ($bad = Words::wrong("{$c->subject} {$c->subject_b} {$c->body}")) {
                $out[] = 'We do not know this blank: '.implode(', ', $bad).'.';
            }
            if (! $c->button || ! $c->link) {
                $out[] = 'Choose where the button goes.';
            } elseif (! Places::live($c->link)) {
                $out[] = 'The page behind the button is not live yet.';
            }
            if ($c->tested_revision !== $c->revision) {
                $out[] = 'Send yourself a test of this version.';
            }
        } elseif ($c->template === null || ! $c->template->newQuery()->usable()->whereKey($c->template_id)->exists()) {
            $out[] = 'Choose a template that WhatsApp approved.';
        }
        if (! Connection::query()->where('provider', $c->channel)->where('status', 'on')->exists()) {
            $out[] = ($c->channel === 'email' ? 'Email' : 'WhatsApp').' is not connected. An administrator does this under Integrations.';
        }
        if (trim($this->settings->text('billing.legal_name')) === '' || trim($this->settings->text('billing.address')) === '') {
            $out[] = 'Add the registered company name and address in Settings. People must see who writes to them.';
        }

        return $out;
    }

    /** Small campaigns can go without a second person once HQ has set a limit. */
    public function free(int $people): bool
    {
        return $people <= (int) $this->settings->get('marketing.approve_above');
    }

    public function ask(Campaign $c, User $by, bool $mayApprove): string
    {
        return DB::transaction(function () use ($c, $by, $mayApprove): string {
            $now = Campaign::query()->whereKey($c->id)->lockForUpdate()->firstOrFail();
            $this->mustBe($now, ['draft', 'review']);
            if ($m = $this->missing($now)) {
                throw ValidationException::withMessages(['send' => $m[0]]);
            }
            $n = $this->audience->count($now)['in'];
            if ($n === 0) {
                throw ValidationException::withMessages(['send' => 'Nobody in this group may receive it.']);
            }
            $ok = $mayApprove || $this->free($n);
            $now->update(['counted' => $n, 'note' => null, 'asked_by' => $now->asked_by ?? $by->name, ...($ok ? ['status' => 'approved', 'approved_by' => $by->name, 'approved_at' => now()] : ['status' => 'review', 'asked_by' => $by->name])]);
            Audit::record('Campaigns', $ok ? 'approved' : 'asked', ($ok ? 'Approved' : 'Asked for approval of')." the campaign {$now->name} for {$n} people", $now);

            return $ok ? 'approved' : 'review';
        });
    }

    public function back(Campaign $c, string $note): void
    {
        DB::transaction(function () use ($c, $note): void {
            $now = Campaign::query()->whereKey($c->id)->lockForUpdate()->firstOrFail();
            $this->mustBe($now, ['review', 'approved']);
            $now->update(['status' => 'draft', 'note' => $note, 'approved_by' => null, 'approved_at' => null]);
            Audit::record('Campaigns', 'returned', "Returned the campaign {$now->name}", $now, ['Reason' => ['from' => null, 'to' => $note]]);
        });
    }

    public function stop(Campaign $c): int
    {
        return DB::transaction(function () use ($c): int {
            $now = Campaign::query()->whereKey($c->id)->lockForUpdate()->firstOrFail();
            $this->mustBe($now, ['approved', 'sending']);
            $now->update(['status' => 'stopped', 'finished_at' => now()]);
            $n = $now->messages()->where('status', 'queued')->update(['status' => 'skipped', 'reason' => 'The campaign was stopped']);
            Audit::record('Campaigns', 'stopped', "Stopped the campaign {$now->name} with {$n} messages still waiting", $now);

            return $n;
        });
    }

    /** Starts what is due and closes what is finished. Runs every minute. */
    public function tick(): void
    {
        if (Hours::open(now())) {
            Campaign::query()->where('status', 'approved')->where(fn ($q) => $q->whereNull('send_at')->orWhere('send_at', '<=', now()))->get()->each(fn (Campaign $c) => $this->start($c));
        }
        Campaign::query()->where('status', 'sending')->whereDoesntHave('messages', fn ($q) => $q->whereIn('status', ['queued', 'sending']))->update(['status' => 'sent', 'finished_at' => now()]);
        // A worker that died halfway leaves no answer. We never guess by sending it again.
        Outbox::query()->where('status', 'sending')->where('updated_at', '<', now()->subHours(2))->update(['status' => 'failed', 'reason' => 'We cannot tell whether it left, so we did not send it again']);
    }

    private function start(Campaign $c): void
    {
        DB::transaction(function () use ($c): void {
            $now = Campaign::query()->whereKey($c->id)->where('status', 'approved')->lockForUpdate()->first();
            if ($now === null) {
                return;
            }
            if ($m = $this->missing($now)) {
                $now->update(['status' => 'draft', 'note' => "It did not go out. {$m[0]}", 'approved_by' => null, 'approved_at' => null]);

                return;
            }
            $now->update(['status' => 'sending', 'started_at' => now()]);
            $n = 0;
            // People are chosen now, so someone who said stop this morning is already out.
            $this->audience->walk($now, function (Person $p, ?string $why) use ($now, &$n): void {
                $version = $now->subject_b && $n % 2 === 1 ? 'b' : 'a';
                $o = Outbox::create(['token' => Str::random(40), 'person_id' => $p->id, 'campaign_id' => $now->id, 'channel' => $now->channel, 'kind' => 'marketing', 'version' => $version, 'status' => $why ? 'skipped' : 'queued', 'reason' => $why ? Gate::WHY[$why] : null,
                    'content' => $now->channel === 'email' ? ['subject' => $version === 'b' ? $now->subject_b : $now->subject, 'body' => $now->body, 'button' => $now->button, 'link' => $now->link] : ['template' => $now->template_id]]);
                if ($why === null) {
                    // A steady flow keeps the address trusted by mail providers.
                    SendMessage::dispatch($o->id)->delay(now()->addSeconds(intdiv($n, 2)))->afterCommit();
                    $n++;
                }
            });
            Audit::record('Campaigns', 'started', "The campaign {$now->name} started for {$n} people", $now);
        });
    }

    /** @param list<string> $states */
    private function mustBe(Campaign $c, array $states): void
    {
        if (! in_array($c->status, $states, true)) {
            throw ValidationException::withMessages(['send' => 'Someone has already moved this campaign on. Open it again.']);
        }
    }
}
