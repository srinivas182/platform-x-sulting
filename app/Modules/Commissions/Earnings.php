<?php

namespace App\Modules\Commissions;

use App\Modules\Commissions\Models\Commission;
use App\Modules\Commissions\Models\Note;
use App\Modules\Commissions\Models\Payee;
use App\Modules\Commissions\Models\PayoutItem;
use App\Modules\Crm\Models\Person;

/** What one person sees about their own money. Clients appear as a number, never a name. */
final class Earnings
{
    public function __construct(private Paying $paying) {}

    /** @return array<string, mixed> */
    public function for(Person $p): array
    {
        $lines = Commission::query()->with(['referral', 'lead', 'notes', 'item', 'invoice'])->where('person_id', $p->id)->latest('id')->limit(300)->get();
        $sum = fn (string ...$s): float => (int) Commission::query()->where('person_id', $p->id)->whereIn('status', $s)->sum('amount_cents') / 100;
        $payee = Payee::query()->where('person_id', $p->id)->first();

        return [
            'sums' => ['waiting' => $sum('waiting', 'ready'), 'approved' => $sum('approved'), 'paid' => $sum('paid')],
            'lines' => $lines->map(fn (Commission $c): array => [
                'id' => $c->id, 'reference' => $c->role === 'agent' ? $c->lead->reference : ($c->referral->reference ?? $c->lead->reference), 'role' => $c->role, 'kind' => $c->kind, 'amount' => $c->amount_cents / 100, 'formula' => $c->formula(), 'on' => $c->created_at->toIso8601String(), 'status' => $c->status, 'from' => $c->available_on->format('Y-m-d'),
                'stop' => in_array($c->status, ['waiting', 'ready'], true) ? Review::stop($c) : null, 'ask' => $c->referral !== null && $c->referral->declaration === null && $c->referral->review === 'clear' ? $c->referral->id : null, 'paidOn' => $c->item?->paid_on?->format('Y-m-d'), 'statement' => $c->status === 'paid' ? $c->item?->id : null,
                'notes' => $c->notes->sortBy('id')->values()->map(fn (Note $n): array => ['id' => $n->id, 'mine' => ! $n->from_team, 'name' => $n->name, 'body' => $n->body, 'when' => $n->created_at->toIso8601String()]),
            ]),
            'statements' => PayoutItem::query()->where('person_id', $p->id)->where('status', 'paid')->latest('id')->get()->map(fn (PayoutItem $i): array => ['id' => $i->id, 'number' => $i->statement, 'on' => $i->paid_on?->format('Y-m-d'), 'net' => $i->net_cents / 100]),
            'minimum' => $this->paying->minimum() / 100, 'qualifies' => $payee !== null || $this->paying->qualifies($p->id),
            'payee' => $payee ? ['kind' => $payee->kind, 'name' => $payee->legal_name, 'bank' => $payee->bank, 'last4' => $payee->last4, 'status' => $payee->status, 'note' => $payee->note] : null,
        ];
    }
}
