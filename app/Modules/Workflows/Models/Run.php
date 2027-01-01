<?php

namespace App\Modules\Workflows\Models;

use App\Modules\Crm\Models\Lead;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One lead going through one workflow. It keeps its own copy of the steps, so a later change never touches it.
 *
 * @property int $id
 * @property int $workflow_id
 * @property int $lead_id
 * @property string $event
 * @property list<array<string, mixed>> $steps
 * @property list<string> $ends
 * @property string $stage
 * @property int $at
 * @property int $depth
 * @property int $tries
 * @property 'going'|'waiting'|'asking'|'done'|'ended'|'failed' $status
 * @property Carbon|null $wake_at
 * @property string|null $reason
 * @property Carbon $started_at
 * @property Carbon|null $ended_at
 * @property-read Workflow $workflow
 * @property-read Lead $lead
 */
class Run extends Model
{
    public const array STATUSES = ['going' => 'Working', 'waiting' => 'Waiting', 'asking' => 'Needs a decision', 'done' => 'Finished', 'ended' => 'Stopped early', 'failed' => 'Needs help'];

    public const array LIVE = ['going', 'waiting', 'asking'];

    protected $table = 'workflow_runs';

    protected $guarded = [];

    protected $attributes = ['at' => 0, 'depth' => 0, 'tries' => 0, 'status' => 'going', 'wake_at' => null, 'reason' => null, 'ended_at' => null];

    protected function casts(): array
    {
        return ['steps' => 'array', 'ends' => 'array', 'wake_at' => 'datetime', 'started_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    /** @return BelongsTo<Workflow, $this> */
    public function workflow(): BelongsTo
    {
        return $this->belongsTo(Workflow::class);
    }

    /** @return BelongsTo<Lead, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /** @return HasMany<Log, $this> */
    public function logs(): HasMany
    {
        return $this->hasMany(Log::class);
    }
}
