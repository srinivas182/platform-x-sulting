<?php

namespace App\Modules\Agents\Models;

use App\Models\User;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\Person;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An approved seller. Access opens only after checks, contract, training and approval.
 *
 * @property int $id
 * @property int $person_id
 * @property int|null $user_id
 * @property 'applied'|'training'|'active'|'suspended'|'declined' $status
 * @property string|null $area
 * @property string|null $about
 * @property string|null $checked_by
 * @property string|null $check_note
 * @property Carbon|null $checked_at
 * @property Carbon|null $contract_on
 * @property array{path: string, name: string, size: int}|null $contract
 * @property array<string, string> $training
 * @property string|null $approved_by
 * @property Carbon|null $approved_at
 * @property string|null $reason
 * @property int|null $target_cents
 * @property Carbon $created_at
 * @property-read Person $person
 * @property-read User|null $user
 */
class Agent extends Model
{
    public const array STATUSES = ['applied' => 'Applied', 'training' => 'In training', 'active' => 'Active', 'suspended' => 'Suspended', 'declined' => 'Declined'];

    protected $table = 'agents';

    protected $guarded = [];

    protected $attributes = ['user_id' => null, 'status' => 'applied', 'area' => null, 'about' => null, 'checked_by' => null, 'check_note' => null, 'checked_at' => null, 'contract_on' => null, 'contract' => null, 'training' => '{}', 'approved_by' => null, 'approved_at' => null, 'reason' => null, 'target_cents' => null];

    protected function casts(): array
    {
        return ['checked_at' => 'datetime', 'contract_on' => 'date', 'contract' => 'array', 'training' => 'array', 'approved_at' => 'datetime', 'target_cents' => 'integer'];
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<Lead, $this> */
    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    /** @return list<array{id: string, title: string, text: list<string>, questions: list<array{ask: string, options: list<string>, answer: int, why: string}>}> */
    public static function lessons(): array
    {
        return require database_path('content/agent-training.php');
    }

    public function trained(): bool
    {
        return array_diff(array_column(self::lessons(), 'id'), array_keys($this->training)) === [];
    }
}
