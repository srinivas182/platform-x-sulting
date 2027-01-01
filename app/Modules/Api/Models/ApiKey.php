<?php

namespace App\Modules\Api\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $name
 * @property string $start
 * @property string $hash
 * @property list<string> $rights
 * @property Carbon $expires_on
 * @property string $made_by
 * @property Carbon|null $last_used_at
 * @property Carbon|null $ended_at
 * @property Carbon $created_at
 */
class ApiKey extends Model
{
    /** What a key may do. Each one is chosen by hand, and none can change money, approvals or commission. */
    public const array RIGHTS = ['leads.read' => 'Read leads', 'leads.write' => 'Add leads', 'clients.read' => 'Read companies and people', 'invoices.read' => 'Read invoices'];

    protected $guarded = [];

    protected $hidden = ['hash'];

    protected function casts(): array
    {
        return ['rights' => 'array', 'expires_on' => 'date', 'last_used_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    /**
     * @param  list<string>  $rights
     * @return array{self, string} the record, and the key itself, which exists only now
     */
    public static function issue(string $name, array $rights, int $days, string $by): array
    {
        $key = 'xs_'.Str::random(40);

        return [self::create(['name' => $name, 'start' => substr($key, 0, 9), 'hash' => hash('sha256', $key), 'rights' => $rights, 'expires_on' => now('Africa/Johannesburg')->addDays($days)->toDateString(), 'made_by' => $by]), $key];
    }

    public function works(): bool
    {
        return $this->ended_at === null && $this->expires_on->toDateString() >= now('Africa/Johannesburg')->toDateString();
    }
}
