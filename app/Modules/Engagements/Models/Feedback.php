<?php

namespace App\Modules\Engagements\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $engagement_id
 * @property string $point
 * @property int|null $score
 * @property string|null $words
 * @property string|null $by_name
 * @property Carbon $asked_at
 * @property Carbon|null $answered_at
 * @property-read Engagement $engagement
 */
class Feedback extends Model
{
    public $timestamps = false;

    protected $table = 'engagement_feedback';

    protected $guarded = [];

    protected $attributes = ['score' => null, 'words' => null, 'by_name' => null, 'answered_at' => null];

    protected function casts(): array
    {
        return ['asked_at' => 'datetime', 'answered_at' => 'datetime'];
    }

    /** @return BelongsTo<Engagement, $this> */
    public function engagement(): BelongsTo
    {
        return $this->belongsTo(Engagement::class);
    }
}
