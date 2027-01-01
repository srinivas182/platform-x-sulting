<?php

namespace App\Modules\Billing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Money in, or money back. The amount is always positive; the kind says which way it went.
 *
 * @property int $id
 * @property int $invoice_id
 * @property string $kind payment or refund
 * @property string $method card, bank or other
 * @property int $amount_cents
 * @property string $reference
 * @property string $status started, proof, check, cleared, failed or refused
 * @property string|null $note
 * @property array{path: string, name: string}|null $proof
 * @property Carbon|null $received_on
 * @property string|null $by_name
 * @property Carbon|null $cleared_at
 * @property Carbon $created_at
 * @property-read Invoice $invoice
 */
class Payment extends Model
{
    public const array METHODS = ['card' => 'Online payment', 'bank' => 'Bank transfer', 'other' => 'Other'];

    protected $guarded = [];

    protected $attributes = ['kind' => 'payment', 'status' => 'started', 'note' => null, 'proof' => null, 'received_on' => null, 'by_name' => null, 'cleared_at' => null];

    protected function casts(): array
    {
        return ['proof' => 'array', 'received_on' => 'date', 'cleared_at' => 'datetime'];
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
