<?php

namespace App\Modules\Messaging\Models;

use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Crm\Models\Person;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One message to one person, from a campaign or a workflow.
 *
 * @property int $id
 * @property string $token
 * @property int $person_id
 * @property int|null $campaign_id
 * @property int|null $run_id
 * @property int|null $step
 * @property 'email'|'whatsapp' $channel
 * @property 'marketing'|'service' $kind
 * @property 'a'|'b' $version
 * @property array{subject?: string|null, body?: string|null, button?: string|null, link?: string|null, template?: int|null} $content
 * @property 'queued'|'sending'|'sent'|'skipped'|'failed' $status
 * @property string|null $reason
 * @property string|null $external_id
 * @property Carbon|null $sent_at
 * @property Carbon|null $delivered_at
 * @property Carbon|null $clicked_at
 * @property Carbon|null $stopped_at
 * @property-read Person $person
 * @property-read Campaign|null $campaign
 */
class Outbox extends Model
{
    protected $table = 'outbox';

    protected $guarded = [];

    protected $attributes = ['campaign_id' => null, 'run_id' => null, 'step' => null, 'version' => 'a', 'content' => '{}', 'status' => 'queued', 'reason' => null, 'external_id' => null, 'sent_at' => null, 'delivered_at' => null, 'clicked_at' => null, 'stopped_at' => null];

    protected function casts(): array
    {
        return ['content' => 'array', 'sent_at' => 'datetime', 'delivered_at' => 'datetime', 'clicked_at' => 'datetime', 'stopped_at' => 'datetime'];
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /** @return BelongsTo<Campaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }
}
