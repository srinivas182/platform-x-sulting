<?php

namespace App\Providers;

use App\Modules\Integrations\Connection;
use App\Modules\Settings\Settings;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(Settings::class);
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());
        Password::defaults(fn () => $this->app->isProduction() ? Password::min(12)->uncompromised() : Password::min(12));
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }
        RateLimiter::for('checks', fn (Request $r) => Limit::perMinute(10)->by($r->ip()));
        RateLimiter::for('steps', fn (Request $r) => Limit::perMinute(60)->by($r->ip()));
        RateLimiter::for('forms', fn (Request $r) => [Limit::perMinute(5)->by($r->ip()), Limit::perDay(40)->by($r->ip())]);

        // Mail uses the server connected in HQ, so nobody edits files to set it up.
        Event::listen(JobProcessing::class, function (): void {
            $mail = Connection::query()->where('provider', 'email')->where('status', 'on')->first()?->credentials;
            if ($mail) {
                config([
                    'mail.default' => 'smtp',
                    'mail.mailers.smtp' => ['transport' => 'smtp', 'host' => $mail['host'], 'port' => (int) $mail['port'], 'username' => $mail['username'], 'password' => $mail['password'], 'timeout' => 15],
                    'mail.from' => ['address' => $mail['from'], 'name' => app(Settings::class)->text('brand.name')],
                ]);
                app('mail.manager')->forgetMailers();
            }
        });
    }
}
