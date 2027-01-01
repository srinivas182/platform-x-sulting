<?php

namespace App\Modules\Privacy\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $reference
 * @property string $token
 * @property 'see'|'correct'|'delete'|'object' $kind
 * @property int|null $person_id
 * @property string $name
 * @property string|null $email
 * @property string|null $details
 * @property string|null $checked_how
 * @property Carbon|null $confirmed_at
 * @property Carbon $due_on
 * @property 'open'|'done'|'refused' $status
 * @property string|null $outcome
 * @property string|null $done_by
 * @property Carbon|null $done_at
 * @property Carbon|null $ready_until
 * @property Carbon $created_at
 */
class PrivacyRequest extends Model
{
    public const array KINDS = ['see' => 'See what we hold', 'correct' => 'Correct something', 'delete' => 'Delete my information', 'object' => 'Stop using my information'];

    /** The answer must go out within 30 days. */
    public const int DAYS = 30;

    protected $guarded = [];

    protected $attributes = ['person_id' => null, 'email' => null, 'details' => null, 'checked_how' => null, 'confirmed_at' => null, 'status' => 'open', 'outcome' => null, 'done_by' => null, 'done_at' => null, 'ready_until' => null];

    protected function casts(): array
    {
        return ['confirmed_at' => 'datetime', 'due_on' => 'date', 'done_at' => 'datetime', 'ready_until' => 'datetime'];
    }

    /** @param array<string, mixed> $more */
    public static function start(string $kind, string $name, ?string $email, array $more = []): self
    {
        return self::create(['reference' => 'P-'.Str::upper(Str::random(6)), 'token' => Str::random(48), 'kind' => $kind, 'name' => $name, 'email' => $email ? mb_strtolower(trim($email)) : null, 'due_on' => now('Africa/Johannesburg')->addDays(self::DAYS)->toDateString(), ...$more]);
    }

    /** We know who is asking: they opened the link in their own inbox, or staff wrote down how they checked. */
    public function known(): bool
    {
        return $this->confirmed_at !== null || $this->checked_how !== null;
    }
}
