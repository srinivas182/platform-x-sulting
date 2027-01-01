<?php

namespace App\Modules\Commissions\Models;

use App\Modules\Crm\Models\Person;
use App\Modules\Settings\Settings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Where someone is paid. Everything that could be misused is encrypted.
 *
 * @property int $id
 * @property int $person_id
 * @property 'person'|'company' $kind
 * @property string $legal_name
 * @property string|null $tax_number
 * @property string|null $vat_number
 * @property string $bank
 * @property string $branch
 * @property string $account
 * @property string $account_type
 * @property string $last4
 * @property string $account_key
 * @property 'new'|'ok'|'refused' $status
 * @property float|null $withhold
 * @property string|null $checked_by
 * @property Carbon|null $checked_at
 * @property Carbon|null $changed_at
 * @property string|null $note
 * @property-read Person $person
 */
class Payee extends Model
{
    protected $table = 'payees';

    protected $guarded = [];

    protected $attributes = ['tax_number' => null, 'vat_number' => null, 'status' => 'new', 'withhold' => null, 'checked_by' => null, 'checked_at' => null, 'note' => null, 'changed_at' => null];

    protected function casts(): array
    {
        return ['legal_name' => 'encrypted', 'tax_number' => 'encrypted', 'vat_number' => 'encrypted', 'bank' => 'encrypted', 'branch' => 'encrypted', 'account' => 'encrypted', 'account_type' => 'encrypted', 'withhold' => 'float', 'checked_at' => 'datetime', 'changed_at' => 'datetime'];
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /** Finds the same account on two people without ever reading the number. */
    public static function key(string $branch, string $account): string
    {
        return hash_hmac('sha256', ltrim($branch, '0').':'.ltrim($account, '0'), (string) config('app.key'));
    }

    /** Someone else is paid into the same account. */
    public function shared(): bool
    {
        return self::query()->whereKeyNot($this->id)->where('account_key', $this->account_key)->exists();
    }

    /** The first day we may pay a changed account, or nothing when there is no wait. */
    public function waits(): ?string
    {
        $until = $this->changed_at?->addDays((int) app(Settings::class)->get('payout.bank_wait'));

        return $until?->isFuture() ? $until->timezone('Africa/Johannesburg')->format('j F Y') : null;
    }
}
