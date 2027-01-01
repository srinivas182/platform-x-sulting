<?php

namespace App\Modules\Audit;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property Carbon $occurred_at
 * @property int|null $actor_id
 * @property string $actor_name
 * @property string $area
 * @property string $action
 * @property string $summary
 * @property array<string, array{from: mixed, to: mixed}>|null $changes
 * @property bool $is_money
 */
class AuditEntry extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'changes' => 'array', 'is_money' => 'boolean'];
    }
}
