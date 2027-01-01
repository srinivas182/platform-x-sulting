<?php

namespace App\Modules\Agents\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A company an agent brought that we may already know. HQ decides who keeps it.
 *
 * @property int $id
 * @property int $agent_id
 * @property array<string, mixed> $details
 * @property int|null $person_id
 * @property int|null $company_id
 * @property int|null $lead_id
 * @property 'open'|'given'|'refused' $status
 * @property string|null $note
 * @property string|null $decided_by
 * @property Carbon|null $decided_at
 * @property Carbon $created_at
 * @property-read Agent $agent
 */
class Claim extends Model
{
    protected $table = 'agent_claims';

    protected $guarded = [];

    protected $attributes = ['person_id' => null, 'company_id' => null, 'lead_id' => null, 'status' => 'open', 'note' => null, 'decided_by' => null, 'decided_at' => null];

    protected function casts(): array
    {
        return ['details' => 'array', 'decided_at' => 'datetime'];
    }

    /** @return BelongsTo<Agent, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }
}
