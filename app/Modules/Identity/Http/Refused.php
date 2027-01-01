<?php

namespace App\Modules\Identity\Http;

use App\Models\User;
use App\Modules\Audit\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** Writes down when someone who is signed in tries a private page that is not theirs. */
final class Refused
{
    public static function note(Request $request, int $status): void
    {
        $u = $request->hasSession() ? $request->user() : null;
        // Another person's record answers "not found" in the portal, so nothing is revealed.
        $private = $request->is('hq', 'hq/*') && $status === 403 || $request->is('portal', 'portal/*') && in_array($status, [403, 404], true) && $request->route() !== null;
        if ($u instanceof User && $private) {
            rescue(function () use ($u, $request): void {
                if (Cache::add('refused:'.$u->id.':'.sha1($request->path()), 1, now()->addMinutes(10))) {
                    Audit::record('Access', 'refused', "{$u->name} tried to open /{$request->path()} and was refused");
                }
            }, report: false);
        }
    }
}
