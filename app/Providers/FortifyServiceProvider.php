<?php

namespace App\Providers;

use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Models\User;
use App\Modules\Audit\Audit;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;
use Laravel\Fortify\Events\RecoveryCodeReplaced;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\LoginRateLimiter;

class FortifyServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);

        // A removed account fails exactly like a wrong password, so nothing is revealed.
        Fortify::authenticateUsing(function (Request $request): ?User {
            $user = User::query()->where('email', $request->string('email')->trim()->lower()->value())->first();
            $valid = Hash::check($request->string('password')->value(), $user->password ?? self::dummyHash());

            return $valid && $user?->suspended_at === null ? $user : null;
        });

        Fortify::loginView(fn () => Inertia::render('auth/login'));
        Fortify::requestPasswordResetLinkView(fn () => Inertia::render('auth/forgot-password'));
        Fortify::resetPasswordView(fn (Request $r) => Inertia::render('auth/reset-password', ['token' => $r->route('token'), 'email' => $r->query('email', '')]));
        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/two-step-challenge'));
        Fortify::confirmPasswordView(fn () => Inertia::render('auth/confirm-password'));

        RateLimiter::for('login', fn (Request $r) => [
            Limit::perMinute(5)->by(app(LoginRateLimiter::class)->throttleKeyFor($r)),
            Limit::perMinute(30)->by('login-ip:'.$r->ip()),
        ]);
        RateLimiter::for('two-factor', fn (Request $r) => Limit::perMinute(5)->by($r->session()->get('login.id')));

        Event::listen(fn (Login $e) => Audit::record('Sign-in', 'signed in', "{$this->nameOf($e->user)} signed in", actor: $this->user($e->user)));
        Event::listen(fn (PasswordReset $e) => Audit::record('Sign-in', 'reset', "{$this->nameOf($e->user)} chose a new password", actor: $this->user($e->user)));
        Event::listen(fn (TwoFactorAuthenticationConfirmed $e) => Audit::record('Sign-in', 'two-step on', "{$this->nameOf($e->user)} turned on two-step sign-in", actor: $this->user($e->user)));
        Event::listen(fn (TwoFactorAuthenticationDisabled $e) => Audit::record('Sign-in', 'two-step off', "{$this->nameOf($e->user)} turned off two-step sign-in", actor: $this->user($e->user)));
        Event::listen(fn (RecoveryCodeReplaced $e) => Audit::record('Sign-in', 'recovery code', "{$this->nameOf($e->user)} used a recovery code", actor: $this->user($e->user)));
    }

    private static function dummyHash(): string
    {
        static $hash = null;

        return $hash ??= Hash::make('not-a-real-password');
    }

    private function user(mixed $user): ?User
    {
        return $user instanceof User ? $user : null;
    }

    private function nameOf(mixed $user): string
    {
        return $this->user($user)->name ?? 'Someone';
    }
}
