<?php

namespace App\Models;

use App\Modules\Identity\Permission;
use App\Modules\Identity\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $job_title
 * @property list<string> $roles
 * @property Carbon|null $suspended_at
 * @property Carbon|null $last_seen_at
 * @property Carbon|null $two_factor_confirmed_at
 */
#[Fillable(['name', 'email', 'password', 'job_title', 'roles', 'suspended_at', 'last_seen_at'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, TwoFactorAuthenticatable;

    /** @var array<string, mixed> */
    protected $attributes = [
        'job_title' => null, 'roles' => '[]', 'suspended_at' => null, 'last_seen_at' => null,
        'two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null,
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'roles' => 'array',
            'suspended_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    /** @return list<Role> */
    public function roleList(): array
    {
        return array_values(array_filter(array_map(Role::tryFrom(...), $this->roles)));
    }

    /** Where this person starts after signing in. */
    public function home(): string
    {
        return $this->allows(Permission::HqAccess) ? '/hq' : '/portal';
    }

    public function hasRole(Role $role): bool
    {
        return in_array($role->value, $this->roles, true);
    }

    public function allows(Permission $permission): bool
    {
        if ($this->suspended_at !== null) {
            return false;
        }

        foreach ($this->roleList() as $role) {
            if (in_array($permission, $role->permissions(), true)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    public function permissionNames(): array
    {
        return array_values(array_map(
            fn (Permission $p): string => $p->value,
            array_filter(Permission::cases(), $this->allows(...)),
        ));
    }
}
