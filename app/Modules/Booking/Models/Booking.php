<?php

namespace App\Modules\Booking\Models;

use App\Modules\Enquiries\Models\Enquiry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $reference
 * @property string $token
 * @property int $host_id
 * @property int $enquiry_id
 * @property string $mode
 * @property string $language
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property string $status
 * @property int $moves
 * @property string|null $cancel_reason
 * @property string|null $next_step
 * @property Carbon|null $next_on
 * @property-read Host $host
 * @property-read Enquiry $enquiry
 */
class Booking extends Model
{
    public const int MINUTES = 30;

    public const array STATUSES = ['booked' => 'Booked', 'attended' => 'Attended', 'missed' => 'Missed', 'cancelled' => 'Cancelled'];

    protected $guarded = [];

    protected $attributes = ['status' => 'booked', 'moves' => 0, 'cancel_reason' => null, 'next_step' => null, 'next_on' => null, 'reminded_day_at' => null, 'reminded_hour_at' => null];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'next_on' => 'date', 'reminded_day_at' => 'datetime', 'reminded_hour_at' => 'datetime'];
    }

    /** @return BelongsTo<Host, $this> */
    public function host(): BelongsTo
    {
        return $this->belongsTo(Host::class);
    }

    /** @return BelongsTo<Enquiry, $this> */
    public function enquiry(): BelongsTo
    {
        return $this->belongsTo(Enquiry::class);
    }

    public function canChange(): bool
    {
        return $this->status === 'booked' && $this->starts_at->isFuture();
    }

    public function whenText(): string
    {
        return $this->starts_at->copy()->timezone('Africa/Johannesburg')->format('l j F Y, H:i');
    }
}
