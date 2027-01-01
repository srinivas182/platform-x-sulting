<?php

namespace App\Modules\Commissions\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $number
 * @property 'ready'|'approved'|'done'|'cancelled' $status
 * @property int $prepared_by
 * @property int|null $approved_by
 * @property Carbon|null $approved_at
 * @property Carbon|null $file_at
 * @property string|null $reason
 * @property Carbon $created_at
 * @property-read User $preparer
 * @property-read User|null $approver
 */
class Payout extends Model
{
    public const array STATUSES = ['ready' => 'Waiting for approval', 'approved' => 'Approved, to be paid', 'done' => 'Finished', 'cancelled' => 'Cancelled'];

    protected $table = 'payouts';

    protected $guarded = [];

    protected $attributes = ['status' => 'ready', 'approved_by' => null, 'approved_at' => null, 'file_at' => null, 'reason' => null];

    protected function casts(): array
    {
        return ['approved_at' => 'datetime', 'file_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function preparer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** @return HasMany<PayoutItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(PayoutItem::class);
    }
}
