<?php

namespace App\Modules\Health;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/** Notes screens that take longer than one second, by the kind of page and never by who opened it. */
class Timer
{
    public const int SLOW = 1000;

    public function handle(Request $request, Closure $next): Response
    {
        $from = hrtime(true);
        $response = $next($request);
        $ms = (hrtime(true) - $from) / 1e6;
        rescue(function () use ($request, $ms): void {
            $key = 'speed:'.now()->format('Y-m-d-H');
            Cache::add("{$key}:all", 0, now()->addDays(2));
            Cache::increment("{$key}:all");
            if ($ms > self::SLOW) {
                Cache::add("{$key}:slow", 0, now()->addDays(2));
                Cache::increment("{$key}:slow");
                Trouble::note('slow', $request->method().' /'.ltrim((string) $request->route()?->uri(), '/'));
            }
        }, report: false);

        return $response;
    }

    /** @return array{all: int, slow: int} the last 24 hours */
    public static function day(): array
    {
        $sum = fn (string $w): int => array_sum(array_map(fn (int $h): int => (int) Cache::get('speed:'.now()->subHours($h)->format('Y-m-d-H').":{$w}", 0), range(0, 23)));

        return ['all' => $sum('all'), 'slow' => $sum('slow')];
    }
}
