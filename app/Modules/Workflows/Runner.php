<?php

namespace App\Modules\Workflows;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Booking\Models\Booking;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\Lead;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Messaging\Hours;
use App\Modules\Workflows\Models\Run;
use App\Modules\Workflows\Models\Workflow;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Starts workflows and takes each one through its steps. */
final class Runner
{
    /** A workflow may set off another one, but not forever. */
    public const int DEEP = 3;

    /** One lead can start at most this many runs in a day, whatever happens. */
    public const int DAY = 10;

    /** How deep we are right now, so a loop is seen. */
    private static int $depth = 0;

    public function __construct(private Steps $steps) {}

    public static function depth(): int
    {
        return self::$depth;
    }

    /** Something happened to a lead. $event names it, so the same thing never counts twice. */
    public function fire(string $trigger, ?Lead $lead, string $event, ?string $value = null, int $depth = 0): void
    {
        if ($lead === null) {
            return;
        }
        foreach (Workflow::query()->where('status', 'on')->where('trigger', $trigger)->when($value !== null, fn ($q) => $q->where('trigger_value', $value))->get() as $w) {
            $lead->refresh()->load(['person.company', 'company', 'service', 'owner']);
            if ($depth >= self::DEEP || Run::query()->where('lead_id', $lead->id)->where('started_at', '>=', now()->subDay())->count() >= self::DAY) {
                report(new \RuntimeException("Workflow {$w->id} was not started again for lead {$lead->id}, to stop a loop."));

                continue;
            }
            // One at a time for the same lead, so nobody gets the same message twice.
            if (Run::query()->where('workflow_id', $w->id)->where('lead_id', $lead->id)->whereIn('status', Run::LIVE)->exists()) {
                continue;
            }
            foreach ($w->conditions as $c) {
                if (! $this->steps->holds($c, $lead)) {
                    continue 2;
                }
            }
            $new = DB::table('workflow_runs')->insertOrIgnore(['workflow_id' => $w->id, 'lead_id' => $lead->id, 'event' => $event, 'steps' => json_encode($w->steps), 'ends' => json_encode($w->ends), 'stage' => $lead->stage, 'depth' => $depth, 'at' => 0, 'tries' => 0, 'status' => 'going', 'started_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            if ($new) {
                Advance::dispatch((int) Run::query()->where('workflow_id', $w->id)->where('event', $event)->value('id'))->afterCommit();
            }
        }
    }

    /** Goes on until there is something to wait for. */
    public function advance(int $id): void
    {
        while ($this->step($id)) {
        }
    }

    private function step(int $id): bool
    {
        $before = self::$depth;
        try {
            return DB::transaction(function () use ($id): bool {
                $r = Run::query()->whereKey($id)->lockForUpdate()->first();
                if ($r === null || ! in_array($r->status, ['going', 'waiting'], true) || ($r->wake_at !== null && $r->wake_at->isFuture())) {
                    return false;
                }
                $r->load(['workflow', 'lead.person.company', 'lead.company', 'lead.service', 'lead.owner']);
                self::$depth = $r->depth + 1;
                $r->wake_at = null;
                if ($why = $this->over($r)) {
                    return $this->end($r, 'ended', $why);
                }
                $s = $r->steps[$r->at] ?? null;
                if ($s === null) {
                    return $this->end($r, 'done', null);
                }
                if ($s['do'] === 'ask') {
                    $this->log($r, 'ok', 'Waiting for a decision');
                    $r->update(['status' => 'asking']);

                    return false;
                }
                if ($s['do'] === 'wait') {
                    $this->log($r, 'ok', $this->steps->tell($s, $r->lead)['text']);
                    $r->update(['status' => 'waiting', 'wake_at' => self::until($s), 'at' => $r->at + 1, 'tries' => 0]);

                    return false;
                }
                if ($s['do'] === 'only') {
                    $t = $this->steps->tell($s, $r->lead);
                    $this->log($r, $t['ok'] ? 'ok' : 'skip', $t['text']);
                    if (! $t['ok']) {
                        return $this->end($r, 'done', null);
                    }
                } else {
                    [$result, $text] = $this->steps->do($s, $r, $r->lead);
                    $this->log($r, $result, $text);
                }
                $r->update(['at' => $r->at + 1, 'tries' => 0, 'status' => 'going']);

                return true;
            });
        } catch (Throwable $e) {
            report($e);
            $r = Run::query()->findOrFail($id);
            $last = $r->tries >= 3;
            $this->log($r, $last ? 'fail' : 'retry', $last ? 'It failed four times and needs a person.' : 'Something went wrong. We try again soon.');
            $r->update($last ? ['status' => 'failed', 'reason' => 'A step did not work', 'ended_at' => now()] : ['status' => 'waiting', 'tries' => $r->tries + 1, 'wake_at' => now()->addMinutes([5, 30, 120][$r->tries])]);

            return false;
        } finally {
            self::$depth = $before;
        }
    }

    public function decide(Run $r, bool $yes, string $name): void
    {
        DB::transaction(function () use ($r, $yes, $name): void {
            $now = Run::query()->whereKey($r->id)->where('status', 'asking')->lockForUpdate()->firstOrFail();
            $this->log($now, $yes ? 'ok' : 'skip', ($yes ? 'Allowed' : 'Stopped')." by {$name}");
            $yes ? $now->update(['status' => 'going', 'at' => $now->at + 1]) : $this->end($now, 'ended', "{$name} said no");
        });
        Advance::dispatch($r->id);
    }

    /** Wakes what is due, and looks for leads that went quiet and invoices that are late. */
    public function tick(): void
    {
        Run::query()->whereIn('status', ['waiting', 'going'])->where(fn ($q) => $q->where('wake_at', '<=', now())->orWhere(fn ($x) => $x->whereNull('wake_at')->where('updated_at', '<', now()->subMinutes(5))))->orderBy('id')->limit(500)->pluck('id')->each(fn ($id) => Advance::dispatch((int) $id));
        foreach (Workflow::query()->where('status', 'on')->where('trigger', 'quiet')->get() as $w) {
            $days = (int) $w->trigger_value;
            $last = fn ($q) => $q->where('kind', '!=', 'sent')->where('happened_at', '>=', now()->subDays($days));
            Lead::query()->open()->where('stage_at', '<', now()->subDays($days))->whereDoesntHave('activities', $last)->whereDoesntHave('enquiries', fn ($q) => $q->where('created_at', '>=', now()->subDays($days)))
                ->whereNotExists(fn ($q) => $q->from('workflow_runs')->whereColumn('lead_id', 'leads.id')->where('workflow_id', $w->id))->limit(200)->get()
                ->each(fn (Lead $l) => $this->fire('quiet', $l, "quiet:{$l->id}", $w->trigger_value));
        }
        foreach (Workflow::query()->where('status', 'on')->where('trigger', 'late')->get() as $w) {
            $day = now('Africa/Johannesburg')->subDays((int) $w->trigger_value)->toDateString();
            // Only bills that became late after it was switched on, so old ones do not all start at once.
            $from = Carbon::parse($w->on_at ?? now())->subDays((int) $w->trigger_value)->toDateString();
            foreach (Invoice::query()->with('lead')->whereIn('state', ['issued', 'part'])->whereBetween('due_on', [$from, $day])->whereNotExists(fn ($q) => $q->from('workflow_runs')->whereRaw("event = 'late:' || invoices.id")->where('workflow_id', $w->id))->limit(200)->get() as $i) {
                $this->fire('late', $i->lead, "late:{$i->id}", $w->trigger_value);
            }
        }
    }

    /** People who answered or moved on are never chased by a machine. */
    private function over(Run $r): ?string
    {
        $l = $r->lead;
        $from = $r->started_at;
        if (in_array('closed', $r->ends, true) && $l->stage !== $r->stage && ! $l->isOpen()) {
            return $l->stage === 'won' ? 'They became a client' : 'The lead was closed';
        }
        if (in_array('paid', $r->ends, true) && str_starts_with($r->event, 'late:') && in_array(Invoice::query()->whereKey((int) substr($r->event, 5))->value('state'), ['paid', 'cancelled', 'refunded'], true)) {
            return 'The invoice is paid';
        }
        if (in_array('booked', $r->ends, true) && Booking::query()->where('created_at', '>', $from)->where('status', '!=', 'cancelled')->whereHas('enquiry', fn ($q) => $q->where('person_id', $l->person_id))->exists()) {
            return 'They booked a call';
        }
        if (in_array('reply', $r->ends, true) && (Activity::query()->where('person_id', $l->person_id)->whereIn('kind', ['reply', 'call', 'met'])->where('happened_at', '>', $from)->exists() || Enquiry::query()->where('person_id', $l->person_id)->where('created_at', '>', $from)->exists())) {
            return 'They replied, or we spoke to them';
        }

        return null;
    }

    /** @param array<string, mixed> $s */
    private static function until(array $s): Carbon
    {
        $n = (int) $s['n'];
        $at = match ($s['unit']) {
            'hours' => now()->addHours($n), 'workdays' => Hours::workday(now(), $n), default => now()->addDays($n)
        };

        return Carbon::instance(Hours::next($at))->utc();
    }

    private function end(Run $r, string $status, ?string $why): bool
    {
        if ($why) {
            $this->log($r, 'skip', $why);
        }
        $r->update(['status' => $status, 'reason' => $why, 'ended_at' => now(), 'wake_at' => null]);

        return false;
    }

    private function log(Run $r, string $result, string $text): void
    {
        $r->logs()->create(['step' => $r->at, 'result' => $result, 'text' => mb_substr($text, 0, 500), 'created_at' => now()]);
    }
}
