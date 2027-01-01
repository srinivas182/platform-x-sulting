<?php

namespace App\Modules\Api\Http;

use App\Modules\Api\Models\ApiKey;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/** Lets another system in with its key, and only as far as that key may go. */
class WithKey
{
    public const int PER_MINUTE = 120;

    public function handle(Request $request, Closure $next, ?string $right = null): Response
    {
        $wrong = 'api-wrong:'.$request->ip();
        if (RateLimiter::tooManyAttempts($wrong, 20)) {
            return self::slow(RateLimiter::availableIn($wrong));
        }
        $given = (string) $request->bearerToken();
        $key = str_starts_with($given, 'xs_') ? ApiKey::query()->where('hash', hash('sha256', $given))->first() : null;
        if ($key === null || ! $key->works()) {
            RateLimiter::hit($wrong, 60);

            return self::error(401, 'wrong_key', $key ? 'This key has ended. Make a new one in HQ.' : 'Send a working key in the Authorization header.');
        }
        $name = "api:{$key->id}";
        if (RateLimiter::tooManyAttempts($name, self::PER_MINUTE)) {
            return self::slow(RateLimiter::availableIn($name));
        }
        RateLimiter::hit($name, 60);
        if ($right !== null && ! in_array($right, $key->rights, true)) {
            return self::error(403, 'not_allowed', "This key may not do this. It needs the right {$right}.");
        }
        if ($key->last_used_at === null || $key->last_used_at->lt(now()->subMinute())) {
            $key->newQuery()->whereKey($key->id)->toBase()->update(['last_used_at' => now()]);
        }
        $request->attributes->set('key', $key);
        $response = $next($request);
        $response->headers->add(['Cache-Control' => 'no-store', 'X-RateLimit-Limit' => (string) self::PER_MINUTE, 'X-RateLimit-Remaining' => (string) RateLimiter::remaining($name, self::PER_MINUTE), 'X-Content-Type-Options' => 'nosniff']);

        return $response;
    }

    /** @param array<string, list<string>> $fields */
    public static function error(int $status, string $code, string $message, array $fields = []): JsonResponse
    {
        return response()->json(['error' => ['code' => $code, 'message' => $message, ...($fields ? ['fields' => $fields] : [])]], $status, ['Cache-Control' => 'no-store']);
    }

    private static function slow(int $seconds): JsonResponse
    {
        return self::error(429, 'too_many', "Too many requests. Try again in {$seconds} seconds.")->withHeaders(['Retry-After' => (string) $seconds]);
    }
}
