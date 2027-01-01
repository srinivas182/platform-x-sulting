<?php

namespace App\Modules\Checks\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $check_id
 * @property int $number
 * @property array<string, mixed> $definition
 * @property string $approver_name
 * @property string $approver_role
 * @property Carbon $created_at
 * @property-read Check $check
 */
class CheckVersion extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['definition' => 'array', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<Check, $this> */
    public function check(): BelongsTo
    {
        return $this->belongsTo(Check::class);
    }
}
