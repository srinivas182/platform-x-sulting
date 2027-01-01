<?php

namespace App\Modules\Website\Http;

use App\Models\User;
use App\Modules\Identity\Permission;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/** Counts public pages per day. It keeps totals only: no address, no device and no cookie. */
class CountView
{
    private const string ROBOTS = '/bot|crawl|spider|facebookexternalhit|whatsapp|preview|slurp|headless|curl|python|monitor/i';

    /** Private pages with a code in the address are never counted. */
    private const string PAGES = '#^(/|/(checks|services|sectors|insights)(/[a-z0-9-]+)?|/[a-z0-9-]+)$#';

    public function handle(Request $request, Closure $next): Response
    {
        $first = ! $request->session()->has('source');
        $r = $next($request);
        $path = '/'.ltrim($request->path(), '/');
        $user = $request->user();
        if ($request->isMethod('GET') && $r->getStatusCode() === 200 && preg_match(self::PAGES, $path) && ! ($user instanceof User && $user->allows(Permission::HqAccess)) && ! preg_match(self::ROBOTS, (string) $request->userAgent()) && ! str_contains((string) $request->header('Purpose').$request->header('Sec-Purpose'), 'prefetch')) {
            $s = (array) $request->session()->get('source', []);
            $channel = mb_strtolower(mb_substr((string) ($s['channel'] ?? $s['from'] ?? ''), 0, 40));
            rescue(fn () => DB::table('page_views')->upsert([['day' => now('Africa/Johannesburg')->toDateString(), 'path' => mb_substr($path, 0, 120), 'channel' => $channel, 'views' => 1, 'visits' => $first ? 1 : 0]], ['day', 'path', 'channel'], ['views' => DB::raw('page_views.views + 1'), 'visits' => DB::raw('page_views.visits + '.($first ? 1 : 0))]));
        }

        return $r;
    }
}
