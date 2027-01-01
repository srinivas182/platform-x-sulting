<?php

namespace App\Modules\Api\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $hook_id
 * @property string $uid
 * @property string $event
 * @property string $body
 * @property 'waiting'|'sent'|'failed' $status
 * @property int $tries
 * @property string|null $answer
 * @property Carbon|null $next_at
 * @property Carbon|null $sent_at
 * @property Carbon $created_at
 * @property-read Hook $hook
 */
class Delivery extends Model
{
    protected $table = 'api_deliveries';

    protected $guarded = [];

    protected $attributes = ['status' => 'waiting', 'tries' => 0, 'answer' => null, 'next_at' => null, 'sent_at' => null];

    protected function casts(): array
    {
        return ['next_at' => 'datetime', 'sent_at' => 'datetime'];
    }

    /** @return BelongsTo<Hook, $this> */
    public function hook(): BelongsTo
    {
        return $this->belongsTo(Hook::class);
    }
}
