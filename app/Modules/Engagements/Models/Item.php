<?php

namespace App\Modules\Engagements\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $engagement_id
 * @property string $kind
 * @property string $stage
 * @property string $title
 * @property string|null $body
 * @property int|null $member_id
 * @property string|null $level
 * @property Carbon|null $due_on
 * @property bool $shared
 * @property 'open'|'done'|'refused' $status
 * @property string|null $answer
 * @property string|null $done_by
 * @property Carbon|null $done_at
 * @property int $position
 * @property-read Engagement $engagement
 * @property-read Member|null $member
 */
class Item extends Model
{
    public const array KINDS = ['task' => 'Task', 'milestone' => 'Milestone', 'approval' => 'Client approval', 'decision' => 'Decision', 'risk' => 'Risk', 'issue' => 'Issue'];

    protected $table = 'engagement_items';

    protected $guarded = [];

    protected $attributes = ['body' => null, 'member_id' => null, 'level' => null, 'due_on' => null, 'shared' => false, 'status' => 'open', 'answer' => null, 'done_by' => null, 'done_at' => null, 'position' => 0];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'shared' => 'boolean', 'done_at' => 'datetime'];
    }

    /** @return BelongsTo<Engagement, $this> */
    public function engagement(): BelongsTo
    {
        return $this->belongsTo(Engagement::class);
    }

    /** @return BelongsTo<Member, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
