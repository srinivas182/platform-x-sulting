<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Modules\Booking\Models\Host;
use App\Modules\Crm\Needs;
use App\Modules\Settings\Settings;
use App\Modules\Website\Models\Page;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    /** Only public pages need to be readable without JavaScript. */
    protected $withoutSsr = ['hq', 'hq/*', 'portal', 'portal/*', 'login', 'two-*', 'invitation/*', 'user/*', 'forgot-password', 'reset-password/*'];

    /** @return array<string, mixed> */
    public function share(Request $request): array
    {
        $settings = app(Settings::class);
        /** @var User|null $user */
        $user = $request->user();

        return [
            ...parent::share($request),
            'todo' => fn (): int => $user && $request->is('hq', 'hq/*') ? app(Needs::class)->count($user) : 0,
            'canBook' => fn (): bool => ! $request->is('hq', 'hq/*') && Host::query()->open()->exists(),
            'pages' => fn (): array => $request->is('hq', 'hq/*') ? [] : Page::query()->whereHas('versions', fn ($q) => $q->where('live_from', '<=', now()))->pluck('slug')->all(),
            'assistant' => fn (): bool => ! $request->is('hq', 'hq/*', 'portal', 'portal/*') && $settings->get('assistant.site') === 'on',
            'brand' => $settings->brand(),
            'me' => $user ? ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'can' => $user->permissionNames(), 'twoStep' => $user->two_factor_confirmed_at !== null, 'home' => $user->home()] : null,
            'flash' => ['success' => fn () => $request->session()->get('success'), 'error' => fn () => $request->session()->get('error'), 'at' => now()->getTimestampMs()],
            'status' => fn () => $request->session()->get('status'),
        ];
    }
}
