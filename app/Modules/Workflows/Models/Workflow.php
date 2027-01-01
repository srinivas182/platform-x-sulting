<?php

namespace App\Modules\Workflows\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * "When this happens, if this is true, do this."
 *
 * @property int $id
 * @property string $name
 * @property string $trigger
 * @property string|null $trigger_value
 * @property list<array{field: string, is: string, value: string}> $conditions
 * @property list<array<string, mixed>> $steps
 * @property list<string> $ends
 * @property 'draft'|'review'|'on'|'off' $status
 * @property int $revision
 * @property int|null $tested_revision
 * @property string|null $asked_by
 * @property string|null $on_by
 * @property Carbon|null $on_at
 * @property int $created_by
 * @property Carbon $updated_at
 */
class Workflow extends Model
{
    public const array STATUSES = ['draft' => 'Draft', 'review' => 'Waiting for approval', 'on' => 'On', 'off' => 'Off'];

    protected $guarded = [];

    protected $attributes = ['trigger_value' => null, 'conditions' => '[]', 'steps' => '[]', 'ends' => '["reply","booked","closed"]', 'status' => 'draft', 'revision' => 1, 'tested_revision' => null, 'asked_by' => null, 'on_by' => null, 'on_at' => null];

    protected function casts(): array
    {
        return ['conditions' => 'array', 'steps' => 'array', 'ends' => 'array', 'on_at' => 'datetime'];
    }

    /** @return HasMany<Run, $this> */
    public function runs(): HasMany
    {
        return $this->hasMany(Run::class);
    }

    /** It writes to clients, so a second look at the words matters most. */
    public function writes(): bool
    {
        return array_intersect(array_column($this->steps, 'do'), ['email', 'whatsapp']) !== [];
    }
}
