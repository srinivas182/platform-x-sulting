<?php

namespace App\Modules\Workflows\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $run_id
 * @property int $step
 * @property 'ok'|'skip'|'retry'|'fail' $result
 * @property string $text
 * @property Carbon $created_at
 */
class Log extends Model
{
    public $timestamps = false;

    protected $table = 'workflow_logs';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
