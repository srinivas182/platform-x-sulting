<?php

namespace App\Modules\Identity\Http;

use App\Models\User;
use App\Modules\Identity\Permission;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Every HQ request: account still active, allowed into HQ, and two-step sign-in finished. */
class EnsureStaff
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var User $user */
        $user = $request->user();
        if ($user->suspended_at !== null) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();

            return to_route('login')->with('error', 'Your access has been removed. Speak to your administrator.');
        }
        abort_unless($user->allows(Permission::HqAccess), 403);
        if ($user->two_factor_confirmed_at === null) {
            return to_route('two-step.setup');
        }
        if ($user->last_seen_at === null || $user->last_seen_at->lt(now()->subMinutes(5))) {
            $user->forceFill(['last_seen_at' => now()])->saveQuietly();
        }

        return $next($request);
    }
}
