<?php

namespace App\Modules\Checks\Models;

use App\Modules\Catalogue\Models\Service;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property int $service_id
 * @property string $slug
 * @property string $name
 * @property array<string, mixed> $definition
 * @property int $revision
 * @property-read Service $service
 * @property-read CheckVersion|null $version
 */
class Check extends Model
{
    protected $guarded = [];

    protected $attributes = ['revision' => 1];

    protected function casts(): array
    {
        return ['definition' => 'array'];
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** @return HasMany<CheckVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(CheckVersion::class)->orderByDesc('number');
    }

    /**
     * The approved version in use.
     *
     * @return HasOne<CheckVersion, $this>
     */
    public function version(): HasOne
    {
        return $this->hasOne(CheckVersion::class)->ofMany('number', 'max');
    }

    /**
     * Visitors can use a check once its scoring is approved and its service is live.
     *
     * @param  Builder<self>  $query
     */
    public function scopeLive(Builder $query): void
    {
        $query->whereHas('versions')->whereHas('service', fn ($q) => $q->whereNotNull('live_at'));
    }
}
