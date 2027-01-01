<?php

namespace App\Modules\Engagements\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $engagement_id
 * @property string $title
 * @property string $kind
 * @property 'once'|'year' $often
 * @property string $start
 * @property string $method
 * @property string $owner_name
 * @property int $found_cents
 * @property int|null $approved_cents
 * @property string|null $approved_by
 * @property Carbon|null $approved_at
 * @property int|null $result_cents
 * @property string|null $result_note
 * @property Carbon|null $result_on
 * @property array{path: string, name: string, size: int}|null $proof
 * @property string|null $query
 * @property 'found'|'approved'|'result'|'realised'|'rejected' $status
 * @property string|null $reason
 * @property int|null $confirmed_user_id
 * @property string|null $confirmed_by
 * @property Carbon|null $confirmed_at
 * @property-read Engagement $engagement
 */
class Value extends Model
{
    public const array KINDS = ['profit' => 'More profit', 'saving' => 'Cost saved', 'cash' => 'Cash released', 'avoided' => 'Loss avoided', 'funding' => 'Funding raised'];

    /** A result waits for the client before it counts as realised. */
    public const array STATUSES = ['found' => 'Found', 'approved' => 'Approved', 'result' => 'Waiting for the client', 'realised' => 'Realised', 'rejected' => 'Not going ahead'];

    protected $table = 'engagement_values';

    protected $guarded = [];

    protected $attributes = ['often' => 'once', 'approved_cents' => null, 'approved_by' => null, 'approved_at' => null, 'result_cents' => null, 'result_note' => null, 'result_on' => null, 'proof' => null, 'query' => null, 'status' => 'found', 'reason' => null, 'confirmed_user_id' => null, 'confirmed_by' => null, 'confirmed_at' => null];

    protected function casts(): array
    {
        return ['found_cents' => 'integer', 'approved_cents' => 'integer', 'result_cents' => 'integer', 'approved_at' => 'datetime', 'result_on' => 'date', 'proof' => 'array', 'confirmed_at' => 'datetime'];
    }

    /** @return BelongsTo<Engagement, $this> */
    public function engagement(): BelongsTo
    {
        return $this->belongsTo(Engagement::class);
    }
}
