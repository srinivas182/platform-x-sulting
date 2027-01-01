<?php

namespace App\Modules\Billing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property bool $from_client
 * @property string $name
 * @property string $body
 * @property Carbon $created_at
 */
class ProposalComment extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['from_client' => 'boolean', 'created_at' => 'datetime'];
    }
}
