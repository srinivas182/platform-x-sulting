<?php

namespace App\Modules\Identity\Http;

use App\Models\User;
use App\Modules\Identity\Role;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Portal guard: role:client,affiliate (any one is enough). */
class HasRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless(array_filter($roles, fn (string $r): bool => $user->hasRole(Role::from($r))) !== [], 403);

        return $next($request);
    }
}
