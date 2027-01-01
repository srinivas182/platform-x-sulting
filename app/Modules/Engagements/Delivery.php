<?php

namespace App\Modules\Engagements;

use App\Modules\Audit\Audit;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Proposal;
use App\Modules\Crm\Models\Activity;
use App\Modules\Engagements\Models\Engagement;
use App\Modules\Engagements\Models\Template;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Opens engagements and moves them through the stages. */
final class Delivery
{
    public function __construct(private Guests $guests) {}

    /** A signed proposal becomes one engagement, with the plan for its service. */
    public function open(Proposal $p): Engagement
    {
        $old = Engagement::query()->where('proposal_id', $p->id)->first();
        if ($old) {
            return $old;
        }
        $p->loadMissing(['lead.person', 'template']);
        $service = $p->template->service_id ?? $p->lead->service_id;
        $e = Engagement::create(['reference' => 'W-'.Str::upper(Str::random(6)), 'proposal_id' => $p->id, 'lead_id' => $p->lead_id, 'service_id' => $service, 'title' => $p->title, 'stage_at' => now(), 'next_step' => 'We will contact you to agree the start.']);
        $plan = Template::query()->where('service_id', $service)->first() ?? Template::query()->whereNull('service_id')->first();
        foreach ($plan->items ?? [] as $n => $i) {
            $e->items()->create(['kind' => $i['kind'], 'stage' => $i['stage'], 'title' => $i['title'], 'shared' => $i['client'] || $i['kind'] === 'approval', 'position' => $n]);
        }
        Activity::log($p->lead, 'engagement', "The work started as {$e->reference}", ['file' => ['href' => "/hq/engagements/{$e->id}", 'label' => 'Open the work']]);
        Audit::record('Work', 'opened', "Opened {$e->reference} from {$p->reference}", $e);

        return $e;
    }

    /**
     * What must be finished before the next stage. An empty list means it can move.
     *
     * @return list<string>
     */
    public function blocks(Engagement $e): array
    {
        $out = [];
        foreach ($e->items as $i) {
            if ($i->stage === $e->stage && $i->status !== 'done' && in_array($i->kind, ['milestone', 'approval'], true)) {
                $out[] = $i->kind === 'approval' ? "The client must approve: {$i->title}" : "Finish the milestone: {$i->title}";
            }
        }
        if ($e->papers->contains(fn ($p): bool => $p->finding && in_array($p->status, ['review', 'returned'], true))) {
            $out[] = 'A finding is still being reviewed.';
        }
        if ($e->stage === 'setup') {
            if ($e->owner_id === null) {
                $out[] = 'Choose who leads the work.';
            }
            if (! $e->members->contains(fn ($m): bool => $m->side === 'client' && $m->main && $m->ended_at === null)) {
                $out[] = 'Invite the client’s main contact.';
            }
        }
        if ($e->stage === 'drive' && $e->values->contains(fn ($v): bool => in_array($v->status, ['approved', 'result'], true))) {
            $out[] = 'Some approved value has no confirmed result yet.';
        }

        return $out;
    }

    /** True while the first invoice is not fully paid. It is a warning and never a block. */
    public function unpaid(Engagement $e): bool
    {
        return $e->stage === 'setup' && $e->proposal_id !== null && Invoice::query()->where('proposal_id', $e->proposal_id)->whereIn('state', ['issued', 'part'])->exists();
    }

    public function move(Engagement $e, string $to, ?string $reason): void
    {
        $keys = array_keys(Engagement::STAGES);
        $from = (int) array_search($e->stage, $keys, true);
        $at = (int) array_search($to, $keys, true);
        if ($at > $from + 1 || $at === $from) {
            throw ValidationException::withMessages(['stage' => 'Move one stage at a time.']);
        }
        if ($at > $from && ($b = $this->blocks($e)) !== []) {
            throw ValidationException::withMessages(['stage' => $b[0]]);
        }
        if ($at < $from && ! $reason) {
            throw ValidationException::withMessages(['reason' => 'Say why it goes back.']);
        }
        if ($to === 'closed' && ! $e->values->contains('status', 'realised') && ! $reason) {
            throw ValidationException::withMessages(['reason' => 'No value is confirmed yet. Say why, or ask the client to confirm it first.']);
        }
        $old = $e->stage;
        $e->update(['stage' => $to, 'stage_at' => now(), 'closed_at' => $to === 'closed' ? now() : null, 'no_value_reason' => $to === 'closed' && ! $e->values->contains('status', 'realised') ? $reason : null, 'next_step' => $to === 'closed' ? null : $e->next_step, 'next_on' => $to === 'closed' ? null : $e->next_on]);
        if ($at > $from && isset(Engagement::ASKS[$old]) && ! $e->feedback()->where('point', $old)->exists()) {
            $e->feedback()->create(['point' => $old, 'asked_at' => now()]);
            $this->guests->tell($e, 'We would like to know how we are doing');
        } elseif ($at > $from) {
            $this->guests->tell($e, 'Your work moved to the next stage');
        }
        Audit::record('Work', 'moved', "Moved {$e->reference} to ".Engagement::STAGES[$to], $e, ['Stage' => ['from' => Engagement::STAGES[$old], 'to' => Engagement::STAGES[$to]], ...($reason ? ['Reason' => ['from' => null, 'to' => $reason]] : [])]);
        Activity::log($e->lead, 'engagement', "{$e->reference} moved to ".Engagement::STAGES[$to], ['file' => ['href' => "/hq/engagements/{$e->id}", 'label' => 'Open the work']]);
    }
}
