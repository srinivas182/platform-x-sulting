<?php

namespace App\Modules\Sharing\Models;

use App\Modules\Catalogue\Models\Sector;
use App\Modules\Catalogue\Models\Service;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An approved picture and words that people share from their own accounts.
 *
 * @property int $id
 * @property string $name
 * @property int|null $service_id
 * @property int|null $sector_id
 * @property string|null $campaign
 * @property string $headline
 * @property string $line
 * @property string $look
 * @property array<string, string> $texts
 * @property 'draft'|'review'|'live'|'withdrawn' $status
 * @property Carbon|null $live_from
 * @property Carbon|null $live_until
 * @property string|null $asked_by
 * @property string|null $approved_by
 * @property Carbon|null $approved_at
 * @property string|null $note
 * @property Carbon $updated_at
 * @property-read Service|null $service
 * @property-read Sector|null $sector
 */
class Card extends Model
{
    public const array LOOKS = ['navy' => 'Navy', 'light' => 'White', 'gold' => 'Gold'];

    /** How a link was sent. The short form goes in the address. */
    public const array CHANNELS = ['wa' => 'WhatsApp', 'li' => 'LinkedIn', 'fb' => 'Facebook', 'x' => 'X', 'ig' => 'Instagram', 'em' => 'Email', 'qr' => 'QR code', 'link' => 'Link'];

    protected $table = 'share_cards';

    protected $guarded = [];

    protected $attributes = ['service_id' => null, 'sector_id' => null, 'campaign' => null, 'look' => 'navy', 'status' => 'draft', 'live_from' => null, 'live_until' => null, 'asked_by' => null, 'approved_by' => null, 'approved_at' => null, 'note' => null];

    protected function casts(): array
    {
        return ['texts' => 'array', 'live_from' => 'datetime', 'live_until' => 'datetime', 'approved_at' => 'datetime'];
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** @return BelongsTo<Sector, $this> */
    public function sector(): BelongsTo
    {
        return $this->belongsTo(Sector::class);
    }

    /**
     * Approved, in its dates, and about a service people can really use today.
     *
     * @param  Builder<self>  $q
     */
    public function scopeLive(Builder $q): void
    {
        $q->where('status', 'live')->where(fn ($w) => $w->whereNull('live_from')->orWhere('live_from', '<=', now()))->where(fn ($w) => $w->whereNull('live_until')->orWhere('live_until', '>', now()))
            ->where(fn ($w) => $w->whereNull('service_id')->orWhereHas('service', fn ($s) => $s->whereNotNull('live_at')));
    }

    /** @return 'draft'|'review'|'live'|'withdrawn'|'expired'|'later'|'service' */
    public function shown(): string
    {
        return match (true) {
            $this->status !== 'live' => $this->status,
            $this->live_until?->isPast() === true => 'expired',
            $this->live_from?->isFuture() === true => 'later',
            $this->service !== null && $this->service->live_at === null => 'service',
            default => 'live',
        };
    }
}
