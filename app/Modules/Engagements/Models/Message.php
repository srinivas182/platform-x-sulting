<?php

namespace App\Modules\Engagements\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $engagement_id
 * @property int|null $member_id
 * @property bool $from_team
 * @property int $user_id
 * @property string $name
 * @property string $body
 * @property Carbon $created_at
 */
class Message extends Model
{
    public $timestamps = false;

    protected $table = 'engagement_messages';

    protected $guarded = [];

    protected $attributes = ['member_id' => null];

    protected function casts(): array
    {
        return ['from_team' => 'boolean', 'created_at' => 'datetime'];
    }
}
