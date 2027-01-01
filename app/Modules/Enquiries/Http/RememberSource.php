<?php

namespace App\Modules\Enquiries\Http;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Notes how a visitor first arrived, in their own session, so an enquiry can show where it came from. */
class RememberSource
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET') && ! $request->session()->has('source')) {
            $referrer = parse_url((string) $request->headers->get('referer'), PHP_URL_HOST);
            $clean = fn (string $k): ?string => is_string($request->query($k)) ? mb_substr(strip_tags($request->query($k)), 0, 80) : null;
            $request->session()->put('source', [
                'landed' => '/'.ltrim($request->path(), '/'),
                'from' => is_string($referrer) && $referrer !== $request->getHost() ? $referrer : null,
                'campaign' => $clean('utm_campaign'), 'channel' => $clean('utm_source'),
            ]);
        }

        return $next($request);
    }
}
