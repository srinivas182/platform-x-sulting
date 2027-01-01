<?php

namespace App\Modules\Engagements\Models;

use App\Modules\Catalogue\Models\Service;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int|null $service_id
 * @property string $name
 * @property list<array{stage: string, kind: string, title: string, client: bool}> $items
 * @property-read Service|null $service
 */
class Template extends Model
{
    protected $table = 'engagement_templates';

    protected $guarded = [];

    protected $attributes = ['service_id' => null];

    protected function casts(): array
    {
        return ['items' => 'array'];
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }
}
