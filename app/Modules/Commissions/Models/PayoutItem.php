<?php

namespace App\Modules\Commissions\Models;

use App\Modules\Crm\Models\Person;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $payout_id
 * @property int $person_id
 * @property string $statement
 * @property int $gross_cents
 * @property float $withhold
 * @property int $tax_cents
 * @property int $net_cents
 * @property array{name: string, bank: string, branch: string, account: string, type: string, tax: string|null, vat: string|null} $bank
 * @property string $last4
 * @property 'waiting'|'paid'|'failed' $status
 * @property Carbon|null $paid_on
 * @property string|null $problem
 * @property-read Payout $payout
 * @property-read Person $person
 */
class PayoutItem extends Model
{
    protected $table = 'payout_items';

    protected $guarded = [];

    protected $attributes = ['status' => 'waiting', 'paid_on' => null, 'problem' => null];

    protected function casts(): array
    {
        return ['gross_cents' => 'integer', 'withhold' => 'float', 'tax_cents' => 'integer', 'net_cents' => 'integer', 'bank' => 'encrypted:array', 'paid_on' => 'date'];
    }

    /** @return BelongsTo<Payout, $this> */
    public function payout(): BelongsTo
    {
        return $this->belongsTo(Payout::class);
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /** @return HasMany<Commission, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(Commission::class);
    }
}
