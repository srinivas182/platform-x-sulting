<?php

namespace App\Modules\Crm\Models;

use App\Modules\Catalogue\Models\Sector;
use App\Modules\Crm\Keys;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $name_key
 * @property string|null $domain
 * @property string|null $town
 * @property string|null $size
 * @property int|null $sector_id
 * @property bool $is_public_sector
 * @property string|null $billing_address
 * @property string|null $vat_number
 * @property int|null $merged_into_id
 * @property Carbon $created_at
 * @property-read Sector|null $sector
 */
class Company extends Model
{
    public const array SIZES = ['1-5' => '1 to 5 people', '6-19' => '6 to 19 people', '20-99' => '20 to 99 people', '100-249' => '100 to 249 people', '250+' => '250 people or more'];

    protected $guarded = [];

    protected $attributes = ['domain' => null, 'town' => null, 'size' => null, 'sector_id' => null, 'is_public_sector' => false, 'billing_address' => null, 'vat_number' => null, 'merged_into_id' => null];

    protected static function booted(): void
    {
        static::saving(function (self $c): void {
            $c->name_key = Keys::company($c->name);
            // Government addresses are always public sector, so no reward can be paid on them by mistake.
            if ($c->domain !== null && preg_match('/(^|\.)gov\.za$/', $c->domain)) {
                $c->is_public_sector = true;
            }
        });
    }

    protected function casts(): array
    {
        return ['is_public_sector' => 'boolean'];
    }

    /** @return BelongsTo<Sector, $this> */
    public function sector(): BelongsTo
    {
        return $this->belongsTo(Sector::class);
    }

    /** @return HasMany<Person, $this> */
    public function people(): HasMany
    {
        return $this->hasMany(Person::class)->whereNull('merged_into_id')->orderBy('name');
    }

    /** @return HasMany<Lead, $this> */
    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class)->latest('id');
    }

    /** @param Builder<self> $q */
    public function scopeCurrent(Builder $q): void
    {
        $q->whereNull('merged_into_id');
    }
}
