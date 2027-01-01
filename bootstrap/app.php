<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use App\Models\User;
use App\Modules\Api\Http\ApiProblem;
use App\Modules\Health\Timer;
use App\Modules\Health\Trouble;
use App\Modules\Identity\Http\Allow;
use App\Modules\Identity\Http\EnsureGuest;
use App\Modules\Identity\Http\EnsureStaff;
use App\Modules\Identity\Http\HasRole;
use App\Modules\Identity\Http\Refused;
use App\Modules\Settings\Settings;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(prepend: [Timer::class], append: [SecurityHeaders::class, HandleInertiaRequests::class]);
        $middleware->api(prepend: [Timer::class]);
        $middleware->alias(['staff' => EnsureStaff::class, 'guest.portal' => EnsureGuest::class, 'role' => HasRole::class, 'allow' => Allow::class]);
        // Paystack and WhatsApp sign their notices. Mail programs press the stop button by themselves, with a private code.
        $middleware->preventRequestForgery(except: ['webhooks/paystack', 'webhooks/whatsapp', 'stop/*']);
        $middleware->redirectGuestsTo('/login');
        $middleware->redirectUsersTo(fn (Request $r): string => $r->user() instanceof User ? $r->user()->home() : '/hq');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->report(Trouble::error(...));
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        // Plain-language error pages in the brand, instead of the framework's own.
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            $status = $response->getStatusCode();
            Refused::note($request, $status);
            if ($request->is('api/*')) {
                return ApiProblem::say($e, $status, $response);
            }
            if ($status === 419) {
                return back()->with('error', 'The page was open for a long time. Please try that again.');
            }
            if (in_array($status, [403, 404, 429, 503], true) || ($status === 500 && ! config('app.debug'))) {
                return Inertia::render('error', ['status' => $status, 'brand' => app(Settings::class)->brand()])->toResponse($request)->setStatusCode($status);
            }

            return $response;
        });
    })->create();
