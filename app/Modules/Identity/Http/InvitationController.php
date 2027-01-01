<?php

namespace App\Modules\Identity\Http;

use App\Models\User;
use App\Modules\Audit\Audit;
use App\Modules\Identity\Models\Invitation;
use App\Modules\Identity\Permission;
use App\Modules\Identity\PersonJoined;
use App\Modules\Identity\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class InvitationController
{
    public function show(string $token): Response
    {
        $invitation = Invitation::findByToken($token);

        return Inertia::render('auth/accept-invitation', [
            'token' => $token,
            'invitation' => $invitation?->usable() ? [
                'name' => $invitation->name, 'email' => $invitation->email,
                'roles' => array_map(fn (string $r): string => Role::from($r)->label(), $invitation->roles),
            ] : null,
        ]);
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);
        $user = DB::transaction(function () use ($token, $data): ?User {
            $invitation = Invitation::query()->where('token_hash', hash('sha256', $token))->lockForUpdate()->first();
            if (! $invitation?->usable() || User::query()->where('email', $invitation->email)->exists()) {
                return null;
            }
            $user = User::create(['name' => $data['name'], 'email' => $invitation->email, 'password' => $data['password'], 'roles' => $invitation->roles]);
            $invitation->update(['accepted_at' => now()]);
            Audit::record('People', 'joined', "{$user->name} accepted the invitation", $user, actor: $user);
            event(new PersonJoined($user->id));

            return $user;
        });
        if ($user === null) {
            return to_route('invitation.show', $token);
        }
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->passwordConfirmed();

        // Staff, partners and agents need two-step sign-in. Clients may turn it on later.
        return $user->refresh()->allows(Permission::HqAccess) || $user->hasRole(Role::Partner) || $user->hasRole(Role::Agent) ? to_route('two-step.setup') : redirect('/portal');
    }
}
