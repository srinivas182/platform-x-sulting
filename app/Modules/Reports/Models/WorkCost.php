<?php

namespace App\Modules\Reports\Models;

use App\Modules\Engagements\Models\Engagement;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Money we spent on one piece of client work, such as a partner fee.
 *
 * @property int $id
 * @property int $engagement_id
 * @property string $text
 * @property int $cents
 * @property Carbon $spent_on
 * @property string $by_name
 * @property-read Engagement $engagement
 */
class WorkCost extends Model
{
    protected $table = 'work_costs';

    protected $guarded = [];

    protected $attributes = [];

    protected function casts(): array
    {
        return ['cents' => 'integer', 'spent_on' => 'date'];
    }

    /** @return BelongsTo<Engagement, $this> */
    public function engagement(): BelongsTo
    {
        return $this->belongsTo(Engagement::class);
    }
}
