<?php

namespace App\Modules\Website\Http;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps a finished public page for half a minute, so many visitors at once do not make the same page again and again.
 * Only for visitors who are not signed in and have nothing of their own on the page. A change in HQ counts at once.
 */
class QuickPage
{
    private const int SECONDS = 30;

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('GET') || $request->user() || $request->getQueryString() || $request->headers->has('X-Inertia') || $request->session()->hasAny(['success', 'error', 'errors', 'status', 'inertia.flash_data'])) {
            return $next($request);
        }
        $key = 'page:'.Cache::get('page:version', 0).':'.sha1($request->getSchemeAndHttpHost().'/'.$request->path().filemtime(public_path('build/manifest.json')));
        $nonce = (string) Vite::cspNonce();
        $kept = rescue(fn () => Cache::get($key), report: false);
        if (is_array($kept)) {
            // Each visitor gets a new one-time code for scripts.
            return response(str_replace($kept['nonce'], $nonce, $kept['html']), 200, ['Content-Type' => 'text/html; charset=utf-8', 'Vary' => 'X-Inertia']);
        }
        $r = $next($request);
        if ($r->getStatusCode() === 200 && $nonce !== '' && str_starts_with((string) $r->headers->get('Content-Type'), 'text/html')) {
            rescue(fn () => Cache::put($key, ['html' => $r->getContent(), 'nonce' => $nonce], self::SECONDS), report: false);
        }

        return $r;
    }

    /** Called when anything that visitors see has changed. */
    public static function forget(): void
    {
        rescue(fn () => Cache::forever('page:version', Str::random(12)), report: false);
    }
}
