<?php

namespace App\Modules\Api\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An address of another system that wants to hear when something happens here.
 *
 * @property int $id
 * @property string $name
 * @property string $url
 * @property string $secret
 * @property list<string> $events
 * @property Carbon|null $paused_at
 * @property string|null $paused_why
 */
class Hook extends Model
{
    public const array EVENTS = ['lead.created' => 'A new lead', 'lead.moved' => 'A lead moves to another stage', 'proposal.signed' => 'A client signs a proposal', 'invoice.sent' => 'An invoice is sent', 'payment.received' => 'A payment arrives', 'person.deleted' => 'A person’s information is deleted'];

    protected $table = 'api_hooks';

    protected $guarded = [];

    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return ['secret' => 'encrypted', 'events' => 'array', 'paused_at' => 'datetime'];
    }

    /** @return HasMany<Delivery, $this> */
    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class);
    }
}
