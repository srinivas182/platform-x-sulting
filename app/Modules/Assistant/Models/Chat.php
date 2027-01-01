<?php

namespace App\Modules\Assistant\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One conversation. A visitor's chat holds no name unless they gave it on purpose.
 *
 * @property int $id
 * @property 'site'|'hq' $kind
 * @property int|null $user_id
 * @property int|null $lead_id
 * @property string|null $page
 * @property 'open'|'handed' $status
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Chat extends Model
{
    protected $table = 'chats';

    protected $guarded = [];

    protected $attributes = ['user_id' => null, 'lead_id' => null, 'page' => null, 'status' => 'open'];

    protected function casts(): array
    {
        return [];
    }

    /** @return HasMany<Message, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }
}
