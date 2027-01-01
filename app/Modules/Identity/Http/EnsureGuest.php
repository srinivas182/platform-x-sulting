<?php

namespace App\Modules\Identity\Http;

use App\Models\User;
use App\Modules\Identity\Role;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Every portal request: account still active and a client, partner, affiliate or agent. Partners and agents also need two-step sign-in. */
class EnsureGuest
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var User $user */
        $user = $request->user();
        if ($user->suspended_at !== null) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();

            return to_route('login')->with('error', 'Your access has been removed. Write to us if this is a mistake.');
        }
        abort_unless($user->hasRole(Role::Client) || $user->hasRole(Role::Partner) || $user->hasRole(Role::Affiliate) || $user->hasRole(Role::Agent), 403);
        if (($user->hasRole(Role::Partner) || $user->hasRole(Role::Agent)) && $user->two_factor_confirmed_at === null) {
            return to_route('two-step.setup');
        }

        return $next($request);
    }
}
