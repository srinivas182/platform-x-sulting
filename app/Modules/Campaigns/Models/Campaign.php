<?php

namespace App\Modules\Campaigns\Models;

use App\Modules\Messaging\Models\Outbox;
use App\Modules\Messaging\Models\WhatsAppTemplate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property 'email'|'whatsapp' $channel
 * @property 'check'|'call'|'read'|'share' $goal
 * @property array{who?: string, services?: list<int>, sectors?: list<int>} $audience
 * @property string|null $subject
 * @property string|null $subject_b
 * @property string|null $body
 * @property string|null $button
 * @property string|null $link
 * @property int|null $template_id
 * @property 'draft'|'review'|'approved'|'sending'|'sent'|'stopped' $status
 * @property Carbon|null $send_at
 * @property int $revision
 * @property int|null $tested_revision
 * @property int|null $counted
 * @property string|null $asked_by
 * @property string|null $approved_by
 * @property Carbon|null $approved_at
 * @property string|null $note
 * @property int $created_by
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property Carbon $updated_at
 * @property-read WhatsAppTemplate|null $template
 */
class Campaign extends Model
{
    public const array STATUSES = ['draft' => 'Draft', 'review' => 'Waiting for approval', 'approved' => 'Planned', 'sending' => 'Going out', 'sent' => 'Sent', 'stopped' => 'Stopped'];

    public const array GOALS = ['check' => 'Finish a free check', 'call' => 'Book a call', 'read' => 'Read something', 'share' => 'Share with a friend'];

    public const array WHO = ['all' => 'Everyone who agreed', 'open' => 'Open leads', 'clients' => 'Clients', 'lost' => 'Lost leads', 'quiet' => 'People we have not spoken to for 90 days'];

    protected $guarded = [];

    protected $attributes = ['channel' => 'email', 'goal' => 'check', 'audience' => '{"who":"all"}', 'subject' => null, 'subject_b' => null, 'body' => null, 'button' => null, 'link' => null, 'template_id' => null, 'status' => 'draft', 'send_at' => null, 'revision' => 1, 'tested_revision' => null, 'counted' => null, 'asked_by' => null, 'approved_by' => null, 'approved_at' => null, 'note' => null, 'started_at' => null, 'finished_at' => null];

    protected function casts(): array
    {
        return ['audience' => 'array', 'send_at' => 'datetime', 'approved_at' => 'datetime', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    /** @return BelongsTo<WhatsAppTemplate, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(WhatsAppTemplate::class, 'template_id');
    }

    /** @return HasMany<Outbox, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(Outbox::class);
    }
}
