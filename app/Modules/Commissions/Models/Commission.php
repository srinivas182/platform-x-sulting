<?php

namespace App\Modules\Commissions\Models;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Sums;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\Person;
use App\Modules\Sharing\Models\Referral;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One line for one payment and one person. A refund adds a line and never changes one.
 *
 * @property int $id
 * @property int $person_id
 * @property 'affiliate'|'agent' $role
 * @property 'earn'|'reverse' $kind
 * @property int|null $referral_id
 * @property int|null $agent_id
 * @property int $lead_id
 * @property int $invoice_id
 * @property int $payment_id
 * @property string $deal
 * @property int $paid_cents
 * @property int $base_cents
 * @property float $rate
 * @property int $raw_cents
 * @property int|null $cap_cents
 * @property int $amount_cents
 * @property Carbon $available_on
 * @property 'waiting'|'ready'|'approved'|'paid'|'cancelled' $status
 * @property string|null $held
 * @property string|null $approved_by
 * @property Carbon|null $approved_at
 * @property int|null $payout_item_id
 * @property Carbon $created_at
 * @property-read Person $person
 * @property-read Referral|null $referral
 * @property-read Lead $lead
 * @property-read Invoice $invoice
 * @property-read PayoutItem|null $item
 */
class Commission extends Model
{
    public const array STATUSES = ['waiting' => 'Waiting', 'ready' => 'To approve', 'approved' => 'Approved', 'paid' => 'Paid', 'cancelled' => 'Cancelled'];

    protected $table = 'commissions';

    protected $guarded = [];

    protected $attributes = ['kind' => 'earn', 'referral_id' => null, 'agent_id' => null, 'cap_cents' => null, 'status' => 'waiting', 'held' => null, 'approved_by' => null, 'approved_at' => null, 'payout_item_id' => null];

    protected function casts(): array
    {
        return ['paid_cents' => 'integer', 'base_cents' => 'integer', 'rate' => 'float', 'raw_cents' => 'integer', 'cap_cents' => 'integer', 'amount_cents' => 'integer', 'available_on' => 'date', 'approved_at' => 'datetime'];
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /** @return BelongsTo<Referral, $this> */
    public function referral(): BelongsTo
    {
        return $this->belongsTo(Referral::class);
    }

    /** @return BelongsTo<Lead, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /** @return BelongsTo<PayoutItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(PayoutItem::class, 'payout_item_id');
    }

    /** @return HasMany<Note, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(Note::class);
    }

    /** The sum in words, so anyone can check it. */
    public function formula(): string
    {
        $rate = rtrim(rtrim(number_format($this->rate, 2, '.', ''), '0'), '.');
        $text = ($this->kind === 'reverse' ? 'Money returned: ' : '').Sums::exact(abs($this->base_cents))." × {$rate}% = ".Sums::exact(abs($this->raw_cents));
        if ($this->amount_cents !== $this->raw_cents && $this->cap_cents !== null) {
            $text .= '. The most for one engagement is '.Sums::exact($this->cap_cents).', so this line is '.Sums::exact($this->amount_cents);
        }

        return $text;
    }
}
