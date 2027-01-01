<?php

namespace App\Modules\Assistant\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An answer a person wrote and another person approved.
 *
 * @property int $id
 * @property string $question
 * @property string $answer
 * @property string|null $link
 * @property string|null $approved_by
 * @property Carbon|null $approved_at
 * @property string $written_by
 * @property Carbon $updated_at
 */
class ReadyAnswer extends Model
{
    protected $table = 'ready_answers';

    protected $guarded = [];

    protected $attributes = ['link' => null, 'approved_by' => null, 'approved_at' => null];

    protected function casts(): array
    {
        return ['approved_at' => 'datetime'];
    }
}
