<?php

namespace App\Modules\Checks\Models;

use App\Modules\Catalogue\Models\Sector;
use App\Modules\Enquiries\Models\Enquiry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $token
 * @property int|null $enquiry_id
 * @property array<string, mixed> $answers
 * @property array<string, mixed> $result
 * @property array<string, string|null> $source
 * @property Carbon $created_at
 * @property-read CheckVersion $version
 * @property-read Sector|null $sector
 * @property-read Enquiry|null $enquiry
 */
class CheckResult extends Model
{
    use MassPrunable;

    public const int KEEP_DAYS = 90;

    public $timestamps = false;

    protected $guarded = [];

    protected $attributes = ['enquiry_id' => null];

    protected function casts(): array
    {
        return ['answers' => 'array', 'result' => 'array', 'source' => 'array', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<CheckVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(CheckVersion::class, 'check_version_id');
    }

    /** @return BelongsTo<Sector, $this> */
    public function sector(): BelongsTo
    {
        return $this->belongsTo(Sector::class);
    }

    /** @return BelongsTo<Enquiry, $this> */
    public function enquiry(): BelongsTo
    {
        return $this->belongsTo(Enquiry::class);
    }

    /**
     * Answers nobody claimed are deleted after 90 days.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->whereNull('enquiry_id')->where('created_at', '<', now()->subDays(self::KEEP_DAYS));
    }
}
