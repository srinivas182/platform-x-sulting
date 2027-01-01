<?php

namespace App\Modules\Engagements\Models;

use App\Models\User;
use App\Modules\Catalogue\Models\Partner;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Someone who may open one engagement.
 *
 * @property int $id
 * @property int $engagement_id
 * @property 'team'|'partner'|'client' $side
 * @property int|null $user_id
 * @property string $name
 * @property string $email
 * @property bool $main
 * @property int|null $partner_id
 * @property string|null $job
 * @property Carbon|null $until
 * @property Carbon|null $ended_at
 * @property Carbon|null $seen_at
 * @property-read Engagement $engagement
 * @property-read Partner|null $partner
 * @property-read User|null $user
 */
class Member extends Model
{
    protected $table = 'engagement_members';

    protected $guarded = [];

    protected $attributes = ['user_id' => null, 'main' => false, 'partner_id' => null, 'job' => null, 'until' => null, 'ended_at' => null, 'seen_at' => null];

    protected function casts(): array
    {
        return ['main' => 'boolean', 'until' => 'date', 'ended_at' => 'datetime', 'seen_at' => 'datetime'];
    }

    /**
     * Access stops on its own: when it is ended, when its last day has passed, and for partners when the work closes
     * or their signed agreement is no longer on record.
     *
     * @param  Builder<self>  $q
     */
    public function scopeActive(Builder $q): void
    {
        $q->whereNull('engagement_members.ended_at')
            ->where(fn ($w) => $w->whereNull('until')->orWhere('until', '>=', now('Africa/Johannesburg')->toDateString()))
            ->where(fn ($w) => $w->where('side', '!=', 'partner')->orWhere(fn ($p) => $p->whereHas('engagement', fn ($e) => $e->whereNull('closed_at'))->whereHas('partner', fn ($x) => $x->whereNotNull('agreement_signed_on')->where('agreement_signed_on', '<=', today()))));
    }

    /** @return BelongsTo<Engagement, $this> */
    public function engagement(): BelongsTo
    {
        return $this->belongsTo(Engagement::class);
    }

    /** @return BelongsTo<Partner, $this> */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
