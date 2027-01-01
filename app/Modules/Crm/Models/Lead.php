<?php

namespace App\Modules\Crm\Models;

use App\Models\User;
use App\Modules\Agents\Models\Agent;
use App\Modules\Booking\Models\Booking;
use App\Modules\Catalogue\Models\Service;
use App\Modules\Enquiries\Models\Enquiry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $reference
 * @property int $person_id
 * @property int|null $company_id
 * @property int|null $service_id
 * @property string $stage
 * @property Carbon $stage_at
 * @property int|null $value_cents
 * @property int|null $owner_id
 * @property int|null $agent_id
 * @property 'found'|'given'|null $agent_how
 * @property int $score
 * @property list<array{label: string, points: int}> $score_why
 * @property array<string, string|null> $source
 * @property string|null $lost_reason
 * @property Carbon|null $first_reply_at
 * @property Carbon|null $alerted_at
 * @property Carbon|null $escalated_at
 * @property Carbon $created_at
 * @property-read Person $person
 * @property-read Company|null $company
 * @property-read Service|null $service
 * @property-read User|null $owner
 * @property-read Agent|null $agent
 * @property-read Activity|null $next
 */
class Lead extends Model
{
    public const array STAGES = ['new' => 'New', 'contacted' => 'Contacted', 'qualified' => 'Good fit', 'meeting' => 'Meeting', 'proposal' => 'Proposal', 'won' => 'Won', 'lost' => 'Lost'];

    public const array OPEN = ['new', 'contacted', 'qualified', 'meeting', 'proposal'];

    public const int HOT = 60;

    public const int WARM = 35;

    /** Days in one stage before a lead looks stuck. */
    public const int STUCK_DAYS = 14;

    protected $guarded = [];

    protected $attributes = ['stage' => 'new', 'company_id' => null, 'service_id' => null, 'value_cents' => null, 'agent_id' => null, 'agent_how' => null, 'owner_id' => null, 'score' => 0, 'score_why' => '[]', 'source' => '{}', 'lost_reason' => null, 'first_reply_at' => null, 'alerted_at' => null, 'escalated_at' => null];

    protected function casts(): array
    {
        return ['stage_at' => 'datetime', 'value_cents' => 'integer', 'score_why' => 'array', 'source' => 'array', 'first_reply_at' => 'datetime', 'alerted_at' => 'datetime', 'escalated_at' => 'datetime'];
    }

    public function isOpen(): bool
    {
        return in_array($this->stage, self::OPEN, true);
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return BelongsTo<Agent, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    /** @return HasMany<Enquiry, $this> */
    public function enquiries(): HasMany
    {
        return $this->hasMany(Enquiry::class);
    }

    /** @return HasMany<Activity, $this> */
    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }

    /**
     * The next thing to do: the open task due soonest.
     *
     * @return HasOne<Activity, $this>
     */
    public function next(): HasOne
    {
        return $this->hasOne(Activity::class)->ofMany(['due_on' => 'min', 'id' => 'min'], fn ($q) => $q->where('kind', 'task')->whereNull('done_at'));
    }

    /** @return HasManyThrough<Booking, Enquiry, $this> */
    public function bookings(): HasManyThrough
    {
        return $this->hasManyThrough(Booking::class, Enquiry::class);
    }

    /** @param Builder<self> $q */
    public function scopeOpen(Builder $q): void
    {
        $q->whereIn('stage', self::OPEN);
    }

    /**
     * Open leads with nothing planned: no task and no coming call.
     *
     * @param  Builder<self>  $q
     */
    public function scopeIdle(Builder $q): void
    {
        $q->whereIn('stage', self::OPEN)->whereDoesntHave('activities', fn ($a) => $a->where('kind', 'task')->whereNull('done_at'))
            ->whereDoesntHave('bookings', fn ($b) => $b->where('bookings.status', 'booked')->where('bookings.ends_at', '>=', now()));
    }
}
