<?php

namespace App\Modules\Assistant\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $chat_id
 * @property 'you'|'bot' $who
 * @property string $body
 * @property array<string, mixed> $extra
 * @property string|null $by
 * @property bool $sure
 * @property bool|null $helped
 * @property string|null $checked_by
 * @property Carbon $created_at
 * @property-read Chat $chat
 */
class Message extends Model
{
    public $timestamps = false;

    protected $table = 'chat_messages';

    protected $guarded = [];

    protected $attributes = ['extra' => '{}', 'by' => null, 'sure' => true, 'helped' => null, 'checked_by' => null];

    protected function casts(): array
    {
        return ['extra' => 'array', 'sure' => 'boolean', 'helped' => 'boolean', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<Chat, $this> */
    public function chat(): BelongsTo
    {
        return $this->belongsTo(Chat::class);
    }
}
