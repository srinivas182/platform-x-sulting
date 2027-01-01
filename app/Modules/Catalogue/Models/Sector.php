<?php

namespace App\Modules\Catalogue\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property string $summary
 * @property array<string, mixed> $content
 * @property bool $is_public
 */
class Sector extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['content' => 'array', 'is_public' => 'boolean'];
    }
}
