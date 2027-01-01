<?php

namespace App\Modules\Engagements;

use App\Models\User;
use App\Modules\Audit\Audit;
use App\Modules\Billing\StaffNotice;
use App\Modules\Catalogue\Models\Partner;
use App\Modules\Engagements\Models\Engagement;
use App\Modules\Engagements\Models\Member;
use App\Modules\Identity\Role;
use App\Modules\Identity\Services\InvitePerson;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/** Who may open an engagement: our team, its clients and its partners. */
final class Guests
{
    public function __construct(private InvitePerson $invite) {}

    public function team(Engagement $e, User $u, ?string $job = null): Member
    {
        $m = Member::query()->firstOrNew(['engagement_id' => $e->id, 'email' => $u->email]);
        if ($m->exists && $m->side !== 'team') {
            throw ValidationException::withMessages(['person' => 'This person is already here in another role.']);
        }
        $m->fill(['side' => 'team', 'user_id' => $u->id, 'name' => $u->name, 'job' => $job ?? $m->job, 'ended_at' => null])->save();

        return $m;
    }

    /** @param array{name: string, email: string, job?: string|null, main?: bool, until?: string|null, partner_id?: int|null} $d */
    public function guest(Engagement $e, User $by, string $side, array $d): void
    {
        DB::transaction(function () use ($e, $by, $side, $d): void {
            $role = $side === 'partner' ? Role::Partner : Role::Client;
            $user = User::query()->where('email', $d['email'])->lockForUpdate()->first();
            if ($user && array_filter($user->roleList(), fn (Role $r): bool => $r->isStaff())) {
                throw ValidationException::withMessages(['email' => 'This person works here. Add them to the team instead.']);
            }
            if ($user?->suspended_at !== null) {
                throw ValidationException::withMessages(['email' => 'This person’s access was removed. An administrator must give it back first.']);
            }
            if ($side === 'partner' && ! Partner::query()->signed()->whereKey($d['partner_id'] ?? 0)->exists()) {
                throw ValidationException::withMessages(['partner_id' => 'This partner has no signed agreement on record. Add it under Services and partners first.']);
            }
            $m = Member::query()->firstOrNew(['engagement_id' => $e->id, 'email' => $d['email']]);
            if ($m->exists && $m->side !== $side) {
                throw ValidationException::withMessages(['email' => 'This person is already here in another role.']);
            }
            $m->fill(['side' => $side, 'user_id' => $user?->id, 'name' => $user->name ?? $d['name'], 'job' => $d['job'] ?? null, 'main' => $side === 'client' && ! empty($d['main']), 'partner_id' => $side === 'partner' ? $d['partner_id'] ?? null : null, 'until' => $d['until'] ?? null, 'ended_at' => null])->save();
            if ($user) {
                $user->update(['roles' => array_values(array_unique([...$user->roles, $role->value]))]);
                DB::afterCommit(fn () => $this->send($m, 'You can now open '.($side === 'partner' ? 'new work' : 'your work').' online'));
            } else {
                $this->invite->send($by, $d['name'], $d['email'], [$role->value]);
            }
            Audit::record('Work', 'added', "Added {$m->name} to {$e->reference} as ".($side === 'partner' ? 'partner' : ($m->main ? 'main client contact' : 'client contact')), $e);
        });
    }

    /** Links everything that was waiting for a person who just joined. */
    public function joined(User $u): void
    {
        $open = Member::query()->where('email', $u->email)->whereNull('user_id')->where('side', '!=', 'team')->get();
        $roles = $u->roles;
        foreach ($open as $m) {
            $m->update(['user_id' => $u->id, 'name' => $u->name]);
            $roles[] = $m->side === 'partner' ? Role::Partner->value : Role::Client->value;
        }
        if ($open->isNotEmpty() && ! array_filter($u->roleList(), fn (Role $r): bool => $r->isStaff())) {
            $u->update(['roles' => array_values(array_unique($roles))]);
        }
    }

    public function end(Member $m): void
    {
        $m->update(['ended_at' => now(), 'main' => false]);
        Audit::record('Work', 'ended access', "Ended {$m->name}'s access to {$m->engagement->reference}", $m->engagement);
    }

    /** Emails say only that something is waiting. What it is stays behind the sign-in. */
    public function tell(Engagement $e, string $line, bool $mainOnly = false): void
    {
        foreach ($e->members()->active()->where('side', 'client')->whereNotNull('user_id')->when($mainOnly, fn ($q) => $q->where('main', true))->get() as $m) {
            DB::afterCommit(fn () => $this->send($m, $line));
        }
    }

    public function send(Member $m, string $line): void
    {
        rescue(fn () => Mail::to($m->email)->queue(new PortalMail($m->name, $line, "/portal/{$m->engagement_id}")));
    }

    public function tellTeam(Engagement $e, string $line, string $tab = ''): void
    {
        $to = $e->owner ?? null;
        if ($to) {
            DB::afterCommit(fn () => rescue(fn () => Mail::to($to->email)->queue(new StaffNotice("{$e->reference}: {$line}", "/hq/engagements/{$e->id}".($tab ? "?tab={$tab}" : '')))));
        }
    }
}
