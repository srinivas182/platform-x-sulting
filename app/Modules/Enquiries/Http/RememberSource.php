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
                'campaign' => $clean('utm_campaign'), 'channel' => $clean('utm_source'), ...$this->kept($request),
            ]);
        }

        return $next($request);
    }

    /**
     * Who sent this visitor, if they asked us to remember it on this device.
     *
     * @return array<string, string|null>
     */
    private function kept(Request $request): array
    {
        $c = $request->cookie('ref');
        $c = is_string($c) ? json_decode($c, true) : null;

        return is_array($c) && isset($c['ref'], $c['ref_at']) && is_string($c['ref']) ? ['ref' => $c['ref'], 'card' => $c['card'] ?? null, 'via' => $c['via'] ?? null, 'ref_at' => $c['ref_at']] : [];
    }
}
