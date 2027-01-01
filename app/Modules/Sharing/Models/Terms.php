<?php

namespace App\Modules\Sharing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One published version of the Share and Earn terms. It is never changed.
 *
 * @property int $id
 * @property int $version
 * @property string $body
 * @property string $checked_by
 * @property string $published_by
 * @property Carbon $published_at
 */
class Terms extends Model
{
    public $timestamps = false;

    protected $table = 'share_terms';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['published_at' => 'datetime'];
    }

    public static function now(): ?self
    {
        return self::query()->orderByDesc('version')->first();
    }
}
