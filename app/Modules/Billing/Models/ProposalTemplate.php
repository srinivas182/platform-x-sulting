<?php

namespace App\Modules\Billing\Models;

use App\Modules\Catalogue\Models\Service;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $service_id
 * @property string $name
 * @property array{summary: string, scope: list<string>, exclusions: list<string>, assumptions: list<string>, timeline: list<array{title: string, text: string}>} $content
 * @property string $terms
 * @property string|null $terms_checked_by
 * @property Carbon|null $terms_checked_at
 * @property-read Service|null $service
 */
class ProposalTemplate extends Model
{
    protected $guarded = [];

    protected $attributes = ['service_id' => null, 'terms_checked_by' => null, 'terms_checked_at' => null];

    protected function casts(): array
    {
        return ['content' => 'array', 'terms_checked_at' => 'datetime'];
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }
}
