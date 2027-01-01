<?php

namespace App\Modules\Commissions\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $commission_id
 * @property bool $from_team
 * @property string $name
 * @property string $body
 * @property Carbon $created_at
 */
class Note extends Model
{
    public $timestamps = false;

    protected $table = 'commission_notes';

    protected $guarded = [];

    protected $attributes = [];

    protected function casts(): array
    {
        return ['from_team' => 'boolean', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<Commission, $this> */
    public function commission(): BelongsTo
    {
        return $this->belongsTo(Commission::class);
    }
}
