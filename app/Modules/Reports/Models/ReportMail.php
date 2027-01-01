<?php

namespace App\Modules\Reports\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Someone asked for a report by email.
 *
 * @property int $id
 * @property int $user_id
 * @property string $view
 * @property 'week'|'month' $every
 * @property Carbon $next_on
 * @property-read User $user
 */
class ReportMail extends Model
{
    protected $table = 'report_mails';

    protected $guarded = [];

    protected $attributes = [];

    protected function casts(): array
    {
        return ['next_on' => 'date'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
