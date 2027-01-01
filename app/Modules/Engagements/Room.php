<?php

namespace App\Modules\Engagements;

use App\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Engagements\Models\Engagement;
use App\Modules\Engagements\Models\Feedback;
use App\Modules\Engagements\Models\Item;
use App\Modules\Engagements\Models\Member;
use App\Modules\Engagements\Models\Message;
use App\Modules\Engagements\Models\Paper;
use App\Modules\Engagements\Models\Value;

/** Prepares what each side sees. The client and partner versions start from nothing and add only what is theirs. */
final class Room
{
    public function __construct(private Delivery $delivery) {}

    /** @return array<string, mixed> */
    public function hq(Engagement $e, User $u, bool $can): array
    {
        $e->load(['lead.person', 'lead.company', 'service', 'owner', 'proposal', 'members.partner', 'items.member', 'papers', 'values', 'messages', 'feedback']);
        $next = $e->nextStage();

        return [
            'work' => [...$this->head($e), 'leadId' => $e->lead_id, 'proposal' => $e->proposal ? ['id' => $e->proposal_id, 'reference' => $e->proposal->reference] : null, 'ownerId' => $e->owner_id, 'blocks' => $can ? $this->delivery->blocks($e) : [], 'unpaid' => $this->delivery->unpaid($e), 'to' => $next, 'noValue' => $e->no_value_reason, 'story' => $e->story, 'storyBy' => $e->story_by, 'hasValue' => $e->values->contains('status', 'realised')],
            'items' => $e->items->sortBy([['position', 'asc'], ['id', 'asc']])->values()->map($this->item(...)),
            'papers' => $e->papers->sortByDesc('id')->values()->map(fn (Paper $p): array => [...$this->paper($p), 'forPartners' => $p->for_partners, 'mine' => $p->author_id === $u->id, 'canReview' => $can && Access::qualified($u) && $p->author_id !== $u->id, 'note' => $p->review_note]),
            'values' => $e->values->sortBy('id')->values()->map($this->value(...)),
            'messages' => $e->messages->sortBy('id')->values()->map(fn (Message $m): array => [...$this->message($m, $m->from_team), 'thread' => $m->member_id]),
            'people' => $e->members->sortBy('id')->values()->map(fn (Member $m): array => ['id' => $m->id, 'side' => $m->side, 'name' => $m->name, 'email' => $m->email, 'main' => $m->main, 'job' => $m->job, 'firm' => $m->partner?->name, 'until' => $m->until?->format('Y-m-d'), 'joined' => $m->user_id !== null, 'ended' => $m->ended_at !== null || $m->until?->isBefore(today()) || ($m->side === 'partner' && $e->closed_at !== null), 'seen' => $m->seen_at?->toIso8601String(), 'userId' => $m->user_id]),
            'feedback' => $e->feedback->sortBy('id')->values()->map(fn (Feedback $f): array => ['id' => $f->id, 'point' => Engagement::STAGES[$f->point], 'score' => $f->score, 'words' => $f->words, 'by' => $f->by_name, 'asked' => $f->asked_at->toIso8601String()]),
        ];
    }

    /** @return array<string, mixed> */
    public function client(Engagement $e, ?Member $m): array
    {
        $e->load(['lead.person', 'lead.company', 'service', 'owner', 'members', 'items.member', 'papers', 'values', 'messages', 'feedback']);
        $main = $m === null || $m->main;
        // A partner is never named to the client here. That is for the lead to agree first.
        $partners = $e->members->where('side', 'partner')->pluck('user_id')->filter()->all();
        $team = $e->members->where('side', 'team')->whereNull('ended_at');

        return [
            'work' => [...$this->head($e), 'main' => $main, 'story' => $e->story, 'askStory' => $main && $e->story === 'asked'],
            'team' => $team->sortByDesc(fn (Member $t): bool => $t->user_id === $e->owner_id)->values()->map(fn (Member $t): array => ['name' => $t->name, 'job' => $t->job]),
            'items' => $e->items->where('shared', true)->sortBy([['position', 'asc'], ['id', 'asc']])->values()->map(fn (Item $i): array => [...$this->item($i), 'who' => null, 'memberId' => null, 'by' => $i->kind === 'approval' ? $i->done_by : null, 'forMe' => $m !== null && $i->member_id === $m->id]),
            'papers' => $e->papers->filter(fn (Paper $p): bool => $p->status === 'shared' && $p->side !== 'partner')->sortByDesc('shared_at')->values()->map(fn (Paper $p): array => [...$this->paper($p), ...(in_array($p->author_id, $partners, true) ? ['by' => 'our team'] : [])]),
            'values' => $e->values->sortBy('id')->values()->map($this->value(...)),
            'messages' => $e->messages->whereNull('member_id')->sortBy('id')->values()->map(fn (Message $x): array => $this->message($x, ! $x->from_team)),
            'feedback' => $main ? $e->feedback->whereNull('answered_at')->sortBy('id')->values()->map(fn (Feedback $f): array => ['id' => $f->id, 'ask' => Engagement::ASKS[$f->point] ?? 'How did we do?']) : [],
            'invoices' => $main ? Invoice::query()->whereNotNull('number')->where('lead_id', $e->lead_id)->where(fn ($q) => $q->where('proposal_id', $e->proposal_id)->orWhereNull('proposal_id'))->latest('id')->get()->map(fn (Invoice $i): array => ['number' => $i->number, 'token' => $i->token, 'label' => $i->label, 'total' => $i->total_cents / 100, 'balance' => max(0, $i->balance_cents) / 100, 'state' => $i->shown(), 'due' => $i->due_on?->format('Y-m-d')]) : null,
            // Sharing is offered only to a happy client with nothing to pay. It never sits beside a price.
            'mayShare' => $m !== null && $e->feedback->contains(fn (Feedback $f): bool => ($f->score ?? 0) >= 4) && ! Invoice::query()->where('lead_id', $e->lead_id)->whereIn('state', ['issued', 'part'])->exists(),
            'proposal' => $main && $e->proposal_id ? $e->proposal()->value('token') : null,
        ];
    }

    /** @return array<string, mixed> */
    public function partner(Engagement $e, Member $m): array
    {
        $e->load(['lead.person', 'lead.company', 'service', 'owner', 'items.member', 'papers', 'messages']);

        return [
            'work' => [...$this->head($e), 'job' => $m->job, 'until' => $m->until?->format('Y-m-d')],
            'items' => $e->items->where('member_id', $m->id)->sortBy('due_on')->values()->map($this->item(...)),
            'papers' => $e->papers->filter(fn (Paper $p): bool => $p->for_partners || $p->author_id === $m->user_id)->sortByDesc('id')->values()->map(fn (Paper $p): array => [...$this->paper($p), 'mine' => $p->author_id === $m->user_id, 'note' => $p->author_id === $m->user_id ? $p->review_note : null]),
            'messages' => $e->messages->where('member_id', $m->id)->sortBy('id')->values()->map(fn (Message $x): array => $this->message($x, ! $x->from_team)),
        ];
    }

    /** @return array<string, mixed> */
    public function head(Engagement $e): array
    {
        return ['id' => $e->id, 'reference' => $e->reference, 'title' => $e->title, 'client' => $e->client(), 'service' => $e->service?->name, 'stage' => $e->stage, 'owner' => $e->owner?->name, 'due' => $e->due_on?->format('Y-m-d'), 'next' => $e->next_step, 'nextOn' => $e->next_on?->format('Y-m-d'), 'closed' => $e->closed_at?->toIso8601String()];
    }

    /** @return array<string, mixed> */
    private function item(Item $i): array
    {
        return ['id' => $i->id, 'kind' => $i->kind, 'stage' => $i->stage, 'title' => $i->title, 'body' => $i->body, 'who' => $i->member?->name, 'memberId' => $i->member_id, 'level' => $i->level, 'due' => $i->due_on?->format('Y-m-d'), 'late' => $i->status === 'open' && $i->due_on !== null && $i->due_on->format('Y-m-d') < now('Africa/Johannesburg')->format('Y-m-d'), 'shared' => $i->shared, 'status' => $i->status, 'answer' => $i->answer, 'by' => $i->done_by, 'done' => $i->done_at?->toIso8601String()];
    }

    /** @return array<string, mixed> */
    private function paper(Paper $p): array
    {
        return ['id' => $p->id, 'finding' => $p->finding, 'title' => $p->title, 'body' => $p->body, 'file' => $p->file['name'] ?? null, 'status' => $p->status, 'side' => $p->side, 'by' => $p->author_name, 'reviewer' => $p->reviewed_at ? $p->reviewer_name : null, 'when' => ($p->shared_at ?? $p->created_at)->toIso8601String()];
    }

    /** @return array<string, mixed> */
    private function value(Value $v): array
    {
        $r = fn (?int $c): ?float => $c === null ? null : $c / 100;

        return ['id' => $v->id, 'title' => $v->title, 'kind' => Value::KINDS[$v->kind], 'kindId' => $v->kind, 'often' => $v->often, 'start' => $v->start, 'method' => $v->method, 'ownerName' => $v->owner_name, 'found' => $r($v->found_cents), 'approved' => $r($v->approved_cents), 'approvedBy' => $v->approved_by, 'result' => $r($v->result_cents), 'resultNote' => $v->result_note, 'resultOn' => $v->result_on?->format('Y-m-d'), 'proof' => $v->proof['name'] ?? null, 'query' => $v->query, 'status' => $v->status, 'reason' => $v->reason, 'by' => $v->confirmed_by, 'when' => $v->confirmed_at?->toIso8601String()];
    }

    /** @return array<string, mixed> */
    private function message(Message $m, bool $mine): array
    {
        return ['id' => $m->id, 'mine' => $mine, 'name' => $m->name, 'body' => $m->body, 'when' => $m->created_at->toIso8601String()];
    }
}
