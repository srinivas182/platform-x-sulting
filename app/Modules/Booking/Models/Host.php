<?php

namespace App\Modules\Booking\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Someone who takes meetings, and when.
 *
 * @property int $id
 * @property int $user_id
 * @property bool $active
 * @property array<int, list<array{from: string, to: string}>> $hours 1 is Monday, 7 is Sunday
 * @property list<int> $service_ids
 * @property list<int> $sector_ids
 * @property list<string> $languages
 * @property int $notice_hours
 * @property int $gap_minutes
 * @property int $most_a_day
 * @property list<array{from: string, to: string}> $away
 * @property string|null $meet_url
 * @property string|null $calendar_url
 * @property list<array{0: string, 1: string}> $calendar_busy
 * @property Carbon|null $calendar_read_at
 * @property string|null $calendar_problem
 * @property-read User $user
 */
class Host extends Model
{
    public const array LANGUAGES = ['English', 'isiZulu', 'isiXhosa', 'Afrikaans', 'Sepedi', 'Setswana', 'Sesotho', 'Xitsonga', 'siSwati', 'Tshivenda', 'isiNdebele'];

    /** A linked calendar we cannot read for this long stops new bookings, so nobody is booked over a real meeting. */
    public const int STALE_HOURS = 24;

    protected $table = 'booking_hosts';

    protected $guarded = [];

    protected $hidden = ['calendar_url', 'calendar_busy'];

    protected $attributes = [
        'active' => false, 'hours' => '{"1":[{"from":"09:00","to":"16:00"}],"2":[{"from":"09:00","to":"16:00"}],"3":[{"from":"09:00","to":"16:00"}],"4":[{"from":"09:00","to":"16:00"}],"5":[{"from":"09:00","to":"13:00"}]}',
        'service_ids' => '[]', 'sector_ids' => '[]', 'languages' => '["English"]', 'notice_hours' => 24, 'gap_minutes' => 15, 'most_a_day' => 5, 'away' => '[]', 'meet_url' => null, 'calendar_url' => null, 'calendar_busy' => '[]', 'calendar_read_at' => null, 'calendar_problem' => null,
    ];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'hours' => 'array', 'service_ids' => 'array', 'sector_ids' => 'array', 'languages' => 'array', 'away' => 'array', 'calendar_url' => 'encrypted', 'calendar_busy' => 'array', 'calendar_read_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<Booking, $this> */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function stale(): bool
    {
        return $this->calendar_url !== null && ($this->calendar_read_at === null || $this->calendar_read_at->lt(now()->subHours(self::STALE_HOURS)));
    }

    /** @param Builder<self> $query */
    public function scopeOpen(Builder $query): void
    {
        $query->where('active', true)->whereHas('user', fn ($q) => $q->whereNull('suspended_at'))
            ->where(fn ($q) => $q->whereNull('calendar_url')->orWhere('calendar_read_at', '>=', now()->subHours(self::STALE_HOURS)));
    }
}
