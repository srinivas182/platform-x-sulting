<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Modules\Settings\Settings;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    /** @return array<string, mixed> */
    public function share(Request $request): array
    {
        $settings = app(Settings::class);
        /** @var User|null $user */
        $user = $request->user();

        return [
            ...parent::share($request),
            'brand' => $settings->brand(),
            'me' => $user ? ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'can' => $user->permissionNames(), 'twoStep' => $user->two_factor_confirmed_at !== null] : null,
            'flash' => ['success' => fn () => $request->session()->get('success'), 'error' => fn () => $request->session()->get('error'), 'at' => now()->getTimestampMs()],
            'status' => fn () => $request->session()->get('status'),
        ];
    }
}
