<?php

namespace App\Modules\Catalogue\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $field
 * @property string $summary
 * @property string|null $website
 * @property Carbon|null $agreement_signed_on
 * @property bool $may_name
 */
class Partner extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['agreement_signed_on' => 'date', 'may_name' => 'boolean'];
    }

    /** @param Builder<self> $query */
    public function scopeSigned(Builder $query): void
    {
        $query->whereNotNull('agreement_signed_on')->where('agreement_signed_on', '<=', today());
    }

    /** @param Builder<self> $query */
    public function scopeShown(Builder $query): void
    {
        $query->whereNotNull('agreement_signed_on')->where('agreement_signed_on', '<=', today())->where('may_name', true);
    }
}
