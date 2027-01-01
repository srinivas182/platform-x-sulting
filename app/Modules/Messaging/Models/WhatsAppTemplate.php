<?php

namespace App\Modules\Messaging\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A message Meta has looked at. Only approved ones can start a conversation.
 *
 * @property int $id
 * @property string $name
 * @property string $language
 * @property string $category
 * @property string $status
 * @property string $body
 * @property int $blanks
 * @property Carbon $seen_at
 */
class WhatsAppTemplate extends Model
{
    protected $table = 'whatsapp_templates';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['seen_at' => 'datetime'];
    }

    /**
     * Approved, and at most one blank, which we fill with the first name.
     *
     * @param  Builder<self>  $q
     */
    public function scopeUsable(Builder $q): void
    {
        $q->where('status', 'APPROVED')->where('blanks', '<=', 1);
    }

    public function text(string $name): string
    {
        return str_replace('{{1}}', $name, $this->body);
    }
}
