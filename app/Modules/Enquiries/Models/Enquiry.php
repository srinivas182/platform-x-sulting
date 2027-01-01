<?php

namespace App\Modules\Enquiries\Models;

use App\Modules\Catalogue\Models\Sector;
use App\Modules\Catalogue\Models\Service;
use App\Modules\Checks\Models\CheckResult;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $reference
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property string|null $company
 * @property string $message
 * @property array<string, string|null> $source
 * @property bool $may_market
 * @property string $consent_text
 * @property string $status
 * @property Carbon|null $first_reply_at
 * @property Carbon $created_at
 * @property-read Service|null $service
 * @property-read Sector|null $sector
 * @property-read CheckResult|null $result
 */
class Enquiry extends Model
{
    public const array STATUSES = ['new' => 'New', 'talking' => 'Talking', 'won' => 'Client', 'closed' => 'Closed'];

    protected $guarded = [];

    protected $attributes = ['status' => 'new', 'first_reply_at' => null];

    protected function casts(): array
    {
        return ['source' => 'array', 'may_market' => 'boolean', 'first_reply_at' => 'datetime'];
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** @return HasOne<CheckResult, $this> */
    public function result(): HasOne
    {
        return $this->hasOne(CheckResult::class);
    }

    /** @return BelongsTo<Sector, $this> */
    public function sector(): BelongsTo
    {
        return $this->belongsTo(Sector::class);
    }
}
