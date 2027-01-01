<?php

namespace App\Modules\Identity\Http;

use App\Models\User;
use App\Modules\Identity\Permission;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Route guard: allow:people.manage or allow:history.view,history.money (any one is enough). */
class Allow
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        /** @var User|null $user */
        $user = $request->user();
        foreach ($permissions as $permission) {
            if ($user?->allows(Permission::from($permission))) {
                return $next($request);
            }
        }
        abort(403);
    }
}
