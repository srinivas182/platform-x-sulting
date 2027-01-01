<?php

namespace App\Modules\Engagements\Models;

use App\Models\User;
use App\Modules\Billing\Models\Proposal;
use App\Modules\Catalogue\Models\Service;
use App\Modules\Crm\Models\Lead;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One paid piece of work for a client.
 *
 * @property int $id
 * @property string $reference
 * @property int|null $proposal_id
 * @property int $lead_id
 * @property int|null $service_id
 * @property string $title
 * @property string $stage
 * @property Carbon $stage_at
 * @property int|null $owner_id
 * @property Carbon|null $due_on
 * @property string|null $next_step
 * @property Carbon|null $next_on
 * @property Carbon|null $closed_at
 * @property string|null $no_value_reason
 * @property string|null $story
 * @property Carbon|null $story_at
 * @property string|null $story_by
 * @property-read Lead $lead
 * @property-read Service|null $service
 * @property-read Proposal|null $proposal
 * @property-read User|null $owner
 */
class Engagement extends Model
{
    /** The Xsulting Way, with what each stage means to a client. */
    public const array STAGES = ['setup' => 'Set up', 'diagnose' => 'Diagnose', 'disrupt' => 'Disrupt', 'design' => 'Design', 'deploy' => 'Deploy', 'drive' => 'Drive', 'closed' => 'Closed'];

    public const array MEANS = ['setup' => 'We agree who does what and the starting numbers.', 'diagnose' => 'We find the real cause, using your numbers.', 'disrupt' => 'We question habits and compare the options.', 'design' => 'We turn the best option into a plan.', 'deploy' => 'We put the plan to work with your team.', 'drive' => 'We measure the result and make it last.', 'closed' => 'The work is finished. Your documents stay here.'];

    /** Feedback is asked when a stage is finished. */
    public const array ASKS = ['diagnose' => 'How has the work been so far?', 'drive' => 'How did we do overall?'];

    protected $guarded = [];

    protected $attributes = ['proposal_id' => null, 'service_id' => null, 'stage' => 'setup', 'owner_id' => null, 'due_on' => null, 'next_step' => null, 'next_on' => null, 'closed_at' => null, 'no_value_reason' => null, 'story' => null, 'story_at' => null, 'story_by' => null];

    protected function casts(): array
    {
        return ['stage_at' => 'datetime', 'due_on' => 'date', 'next_on' => 'date', 'closed_at' => 'datetime', 'story_at' => 'datetime'];
    }

    public function client(): string
    {
        return $this->lead->company->name ?? $this->lead->person->name;
    }

    public function nextStage(): ?string
    {
        $keys = array_keys(self::STAGES);

        return $keys[array_search($this->stage, $keys, true) + 1] ?? null;
    }

    /** @return BelongsTo<Lead, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** @return BelongsTo<Proposal, $this> */
    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class);
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return HasMany<Member, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(Member::class);
    }

    /** @return HasMany<Item, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(Item::class);
    }

    /** @return HasMany<Paper, $this> */
    public function papers(): HasMany
    {
        return $this->hasMany(Paper::class);
    }

    /** @return HasMany<Value, $this> */
    public function values(): HasMany
    {
        return $this->hasMany(Value::class);
    }

    /** @return HasMany<Message, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /** @return HasMany<Feedback, $this> */
    public function feedback(): HasMany
    {
        return $this->hasMany(Feedback::class);
    }
}
