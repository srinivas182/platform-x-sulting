<?php

namespace App\Modules\Crm\Models;

use App\Modules\Crm\Keys;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $company_id
 * @property string $name
 * @property string|null $email
 * @property list<string> $other_emails
 * @property string|null $phone
 * @property string|null $phone_key
 * @property string|null $job
 * @property bool $may_market
 * @property string|null $permission_note
 * @property bool $may_whatsapp
 * @property string|null $whatsapp_note
 * @property int|null $merged_into_id
 * @property Carbon $created_at
 * @property-read Company|null $company
 */
class Person extends Model
{
    protected $table = 'people';

    protected $guarded = [];

    protected $attributes = ['company_id' => null, 'email' => null, 'other_emails' => '[]', 'phone' => null, 'job' => null, 'may_market' => false, 'permission_note' => null, 'may_whatsapp' => false, 'whatsapp_note' => null, 'merged_into_id' => null];

    protected static function booted(): void
    {
        static::saving(function (self $p): void {
            $p->email = $p->email ? mb_strtolower(trim($p->email)) : null;
            $p->phone_key = Keys::phone($p->phone);
        });
    }

    protected function casts(): array
    {
        return ['other_emails' => 'array', 'may_market' => 'boolean', 'may_whatsapp' => 'boolean'];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return HasMany<Lead, $this> */
    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class)->latest('id');
    }

    /** @param Builder<self> $q */
    public function scopeCurrent(Builder $q): void
    {
        $q->whereNull('merged_into_id');
    }

    /** @param Builder<self> $q */
    public function scopeWithEmail(Builder $q, string $email): void
    {
        $email = mb_strtolower(trim($email));
        $q->whereNull('merged_into_id')->where(fn ($w) => $w->where('email', $email)->orWhereJsonContains('other_emails', $email));
    }
}
