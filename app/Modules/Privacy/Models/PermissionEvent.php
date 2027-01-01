<?php

namespace App\Modules\Privacy\Models;

use App\Models\User;
use App\Modules\Crm\Models\Person;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Who agreed to what, for which channel, when and how, and every time it ended. Rows are never changed.
 *
 * @property int $id
 * @property int $person_id
 * @property 'email'|'whatsapp' $channel
 * @property bool $given
 * @property string|null $note
 * @property string $by_name
 * @property Carbon $created_at
 */
class PermissionEvent extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['given' => 'boolean', 'created_at' => 'datetime'];
    }

    /** Called for every new and changed person, so no screen or job can change a permission without a line here. */
    public static function watch(Person $p, bool $new): void
    {
        foreach (['email' => ['may_market', 'permission_note'], 'whatsapp' => ['may_whatsapp', 'whatsapp_note']] as $channel => [$may, $note]) {
            if ($new ? $p->getAttribute($may) : $p->wasChanged($may)) {
                $u = auth()->user();
                self::create(['person_id' => $p->id, 'channel' => $channel, 'given' => (bool) $p->getAttribute($may), 'note' => mb_substr((string) $p->getAttribute($note), 0, 300) ?: null, 'by_name' => $u instanceof User && $u->email !== $p->email ? $u->name : 'The person', 'created_at' => now()]);
            }
        }
    }
}
