<?php

namespace App\Modules\Engagements\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $engagement_id
 * @property bool $finding
 * @property string $title
 * @property string|null $body
 * @property array{path: string, name: string, size: int}|null $file
 * @property 'draft'|'review'|'returned'|'shared' $status
 * @property bool $for_partners
 * @property 'team'|'partner'|'client' $side
 * @property int $author_id
 * @property string $author_name
 * @property int|null $reviewer_id
 * @property string|null $reviewer_name
 * @property Carbon|null $reviewed_at
 * @property string|null $review_note
 * @property Carbon|null $shared_at
 * @property Carbon $created_at
 * @property-read Engagement $engagement
 */
class Paper extends Model
{
    protected $table = 'engagement_papers';

    protected $guarded = [];

    protected $attributes = ['finding' => false, 'body' => null, 'file' => null, 'status' => 'draft', 'for_partners' => false, 'side' => 'team', 'reviewer_id' => null, 'reviewer_name' => null, 'reviewed_at' => null, 'review_note' => null, 'shared_at' => null];

    protected function casts(): array
    {
        return ['finding' => 'boolean', 'file' => 'array', 'for_partners' => 'boolean', 'reviewed_at' => 'datetime', 'shared_at' => 'datetime'];
    }

    /** @return BelongsTo<Engagement, $this> */
    public function engagement(): BelongsTo
    {
        return $this->belongsTo(Engagement::class);
    }
}
