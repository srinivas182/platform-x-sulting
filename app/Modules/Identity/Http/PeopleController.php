<?php

namespace App\Modules\Identity\Http;

use App\Models\User;
use App\Modules\Audit\Audit;
use App\Modules\Identity\Models\Invitation;
use App\Modules\Identity\Permission;
use App\Modules\Identity\Role;
use App\Modules\Identity\Services\InvitePerson;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PeopleController
{
    public function index(): Response
    {
        return Inertia::render('hq/people', [
            'people' => User::query()->where('email', '!=', 'system@localhost')->orderBy('name')->get()->filter($this->isStaff(...))->values()->map(fn (User $u): array => [
                'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'title' => $u->job_title, 'roles' => $u->roles,
                'suspended' => $u->suspended_at !== null, 'twoStep' => $u->two_factor_confirmed_at !== null,
                'lastSeen' => $u->last_seen_at?->toIso8601String(),
            ]),
            'invitations' => Invitation::query()->open()->latest()->get()->filter(fn (Invitation $i): bool => Role::from($i->roles[0])->isStaff())->values()->map(fn (Invitation $i): array => [
                'id' => $i->id, 'name' => $i->name, 'email' => $i->email, 'roles' => $i->roles,
                'expires' => $i->expires_at->toIso8601String(), 'expired' => $i->expires_at->isPast(),
            ]),
            'roles' => array_map(fn (Role $r): array => [
                'id' => $r->value, 'label' => $r->label(), 'summary' => $r->summary(), 'staff' => $r->isStaff(),
                'can' => array_map(fn (Permission $p): string => $p->value, $r->permissions()),
            ], Role::cases()),
            'permissions' => array_map(fn (Permission $p): array => ['id' => $p->value, 'label' => $p->label()], Permission::cases()),
        ]);
    }

    public function invite(Request $request, InvitePerson $invite): RedirectResponse
    {
        $request->merge(['email' => $request->string('email')->trim()->lower()->value()]);
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')],
            'roles' => 'required|array|min:1',
            // Portals for partners, agents, affiliates and clients open in later sprints.
            'roles.*' => ['distinct', Rule::in(array_map(fn (Role $r): string => $r->value, Role::staff()))],
        ], ['email.unique' => 'This person already has an account. Change their roles in the list instead.', 'roles.required' => 'Choose at least one role.']);
        /** @var User $by */
        $by = $request->user();
        $invite->send($by, $data['name'], $data['email'], array_values($data['roles']));

        return back()->with('success', "Invitation sent to {$data['email']}.");
    }

    public function resend(Request $request, Invitation $invitation, InvitePerson $invite): RedirectResponse
    {
        abort_if($invitation->accepted_at !== null || $invitation->withdrawn_at !== null, 404);
        /** @var User $by */
        $by = $request->user();
        $invite->send($by, $invitation->name, $invitation->email, $invitation->roles);

        return back()->with('success', 'A new link was sent. The old one no longer works.');
    }

    public function withdraw(Invitation $invitation): RedirectResponse
    {
        abort_if($invitation->accepted_at !== null, 404);
        $invitation->update(['withdrawn_at' => now()]);
        Audit::record('People', 'withdrew', "Withdrew the invitation for {$invitation->email}", $invitation);

        return back()->with('success', 'Invitation withdrawn. The link no longer works.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        abort_unless($this->isStaff($user), 404);
        $data = $request->validate([
            'job_title' => 'nullable|string|max:120',
            'roles' => 'required|array|min:1',
            'roles.*' => ['distinct', Rule::in(array_map(fn (Role $r): string => $r->value, Role::staff()))],
        ], ['roles.required' => 'Choose at least one role.']);

        DB::transaction(function () use ($user, $data): void {
            $this->lockAdmins();
            if ($user->hasRole(Role::Admin) && ! in_array(Role::Admin->value, $data['roles'], true)) {
                $this->keepOneAdmin($user);
            }
            $user->fill(['job_title' => $data['job_title'] ?? null, 'roles' => array_values($data['roles'])]);
            $changes = Audit::diff($user, ['roles' => 'Roles', 'job_title' => 'Job title']);
            $user->save();
            if ($changes) {
                Audit::record('People', 'changed', "Changed access for {$user->name}", $user, $changes);
            }
        });

        return back()->with('success', "Saved. {$user->name}'s access changes straight away.");
    }

    public function suspend(Request $request, User $user): RedirectResponse
    {
        if ($user->is($request->user())) {
            throw ValidationException::withMessages(['person' => 'You cannot remove your own access. Ask another administrator.']);
        }
        DB::transaction(function () use ($user): void {
            $this->lockAdmins();
            if ($user->hasRole(Role::Admin)) {
                $this->keepOneAdmin($user);
            }
            $user->forceFill(['suspended_at' => now(), 'remember_token' => null])->save();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            Audit::record('People', 'suspended', "Removed access for {$user->name}", $user);
        });

        return back()->with('success', "{$user->name} is signed out everywhere and can no longer sign in.");
    }

    public function restore(User $user): RedirectResponse
    {
        $user->update(['suspended_at' => null]);
        Audit::record('People', 'restored', "Gave access back to {$user->name}", $user);

        return back()->with('success', "{$user->name} can sign in again.");
    }

    /** Clients and partners are managed on the work they belong to. */
    private function isStaff(User $u): bool
    {
        return array_filter($u->roleList(), fn (Role $r): bool => $r->isStaff()) !== [];
    }

    private function lockAdmins(): void
    {
        User::query()->whereJsonContains('roles', Role::Admin->value)->lockForUpdate()->get(['id']);
    }

    private function keepOneAdmin(User $user): void
    {
        $others = User::query()->whereKeyNot($user->id)->whereNull('suspended_at')->whereJsonContains('roles', Role::Admin->value)->exists();
        if (! $others) {
            throw ValidationException::withMessages(['person' => 'This is the only administrator. Make someone else an administrator first.']);
        }
    }
}
