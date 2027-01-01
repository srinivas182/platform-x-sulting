<?php

namespace App\Modules\Sharing\Models;

use App\Models\User;
use App\Modules\Crm\Models\Person;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * One person's own link.
 *
 * @property int $id
 * @property string $code
 * @property int|null $person_id
 * @property int|null $user_id
 * @property bool $show_name
 * @property int|null $terms_id
 * @property Carbon|null $accepted_at
 * @property Carbon|null $paused_at
 * @property string|null $paused_reason
 * @property-read Person|null $person
 * @property-read User|null $user
 */
class Link extends Model
{
    protected $table = 'share_links';

    protected $guarded = [];

    protected $attributes = ['person_id' => null, 'user_id' => null, 'show_name' => true, 'terms_id' => null, 'accepted_at' => null, 'paused_at' => null, 'paused_reason' => null];

    protected function casts(): array
    {
        return ['show_name' => 'boolean', 'accepted_at' => 'datetime', 'paused_at' => 'datetime'];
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

    /** @return HasMany<Referral, $this> */
    public function referrals(): HasMany
    {
        return $this->hasMany(Referral::class);
    }

    public static function forPerson(Person $p): self
    {
        return self::query()->firstOrCreate(['person_id' => $p->id], ['code' => self::code()]);
    }

    public static function forStaff(User $u): self
    {
        return self::query()->firstOrCreate(['user_id' => $u->id], ['code' => self::code()]);
    }

    /** The first name on a card and on the page a friend opens. Empty when the person prefers not to be named. */
    public function firstName(): ?string
    {
        $name = $this->person->name ?? $this->user?->name;

        return $this->show_name && $name ? Str::limit(Str::before(trim($name), ' '), 24, '') : null;
    }

    public function owner(): string
    {
        return $this->person->name ?? $this->user->name ?? 'Someone';
    }

    private static function code(): string
    {
        // No letters or digits that look alike, so a code can be read aloud.
        do {
            $code = '';
            for ($i = 0; $i < 8; $i++) {
                $code .= 'abcdefghjkmnpqrstuvwxyz23456789'[random_int(0, 30)];
            }
        } while (self::query()->where('code', $code)->exists());

        return $code;
    }
}
