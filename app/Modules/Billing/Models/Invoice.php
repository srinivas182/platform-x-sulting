<?php

namespace App\Modules\Billing\Models;

use App\Modules\Crm\Models\Lead;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string|null $number
 * @property string $token
 * @property int $lead_id
 * @property int|null $proposal_id
 * @property string $kind
 * @property string $label
 * @property list<array{text: string, qty: int, each: int}> $lines
 * @property float $vat_rate
 * @property int $net_cents
 * @property int $vat_cents
 * @property int $total_cents
 * @property int $passed_cents
 * @property int $balance_cents
 * @property string $state
 * @property Carbon|null $send_on
 * @property Carbon|null $issued_on
 * @property Carbon|null $due_on
 * @property array{name: string, legal: string, registration: string, vat: string, address: string, bank: string, email: string}|null $seller
 * @property array{name: string, company: string|null, email: string|null, address: string|null, vat: string|null}|null $bill_to
 * @property Carbon|null $reminded_at
 * @property-read Lead $lead
 * @property-read Proposal|null $proposal
 */
class Invoice extends Model
{
    public const array STATES = ['draft' => 'Not sent yet', 'issued' => 'Waiting for payment', 'part' => 'Part paid', 'paid' => 'Paid', 'overdue' => 'Overdue', 'refunded' => 'Refunded', 'cancelled' => 'Cancelled'];

    protected $guarded = [];

    protected $attributes = ['number' => null, 'proposal_id' => null, 'passed_cents' => 0, 'state' => 'draft', 'send_on' => null, 'issued_on' => null, 'due_on' => null, 'seller' => null, 'bill_to' => null, 'reminded_at' => null];

    protected function casts(): array
    {
        return ['lines' => 'array', 'vat_rate' => 'float', 'send_on' => 'date', 'issued_on' => 'date', 'due_on' => 'date', 'seller' => 'array', 'bill_to' => 'array', 'reminded_at' => 'datetime'];
    }

    /** What people see. Overdue depends on today's date, so it is worked out and never stored. */
    public function shown(): string
    {
        return in_array($this->state, ['issued', 'part'], true) && $this->due_on !== null && $this->due_on->format('Y-m-d') < now('Africa/Johannesburg')->format('Y-m-d') ? 'overdue' : $this->state;
    }

    /** @return BelongsTo<Lead, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /** @return BelongsTo<Proposal, $this> */
    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class);
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('id');
    }

    /** @return HasMany<CreditNote, $this> */
    public function credits(): HasMany
    {
        return $this->hasMany(CreditNote::class)->orderBy('id');
    }
}
