<?php

namespace App\Modules\Billing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $number
 * @property int $invoice_id
 * @property string $kind credit or writeoff
 * @property int $amount_cents
 * @property int $vat_cents
 * @property string $reason
 * @property string $by_name
 * @property Carbon $created_at
 */
class CreditNote extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
