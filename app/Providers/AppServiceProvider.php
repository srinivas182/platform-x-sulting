<?php

namespace App\Providers;

use App\Models\User;
use App\Modules\Agents\Models\Agent;
use App\Modules\Billing\Events\MoneyCleared;
use App\Modules\Billing\Events\MoneyReturned;
use App\Modules\Billing\Events\ProposalAccepted;
use App\Modules\Billing\Models\Proposal;
use App\Modules\Booking\Models\Booking;
use App\Modules\Checks\Models\CheckResult;
use App\Modules\Commissions\WorkPayment;
use App\Modules\Crm\Intake;
use App\Modules\Crm\LeadScore;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\Person;
use App\Modules\Engagements\Delivery;
use App\Modules\Engagements\Guests;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Identity\PersonJoined;
use App\Modules\Integrations\Connection;
use App\Modules\Settings\Settings;
use App\Modules\Sharing\Models\Link;
use App\Modules\Sharing\Referrals;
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

        // The website, checks and bookings all feed one client record.
        Enquiry::created(function (Enquiry $e): void {
            app(Intake::class)->take($e);
            app(Referrals::class)->contacted($e);
        });
        Person::created(fn (Person $p) => Link::forPerson($p));
        CheckResult::created(fn (CheckResult $r) => app(Referrals::class)->checked($r));
        CheckResult::saved(function (CheckResult $r): void {
            if ($r->enquiry_id !== null && $r->wasChanged(['enquiry_id', 'opens'])) {
                Lead::query()->whereHas('enquiries', fn ($q) => $q->whereKey($r->enquiry_id))->get()->each(LeadScore::refresh(...));
            }
        });
        Booking::saved(function (Booking $b): void {
            if ($b->wasRecentlyCreated || $b->wasChanged('status')) {
                app(Intake::class)->booked($b);
            }
        });

        Event::listen(MoneyCleared::class, fn (MoneyCleared $e) => WorkPayment::dispatch($e->payment));
        Event::listen(MoneyReturned::class, fn (MoneyReturned $e) => WorkPayment::dispatch($e->payment));
        Event::listen(ProposalAccepted::class, fn (ProposalAccepted $e) => app(Delivery::class)->open(Proposal::query()->findOrFail($e->proposal)));
        Event::listen(PersonJoined::class, fn (PersonJoined $e) => app(Guests::class)->joined(User::query()->findOrFail($e->user)));
        Event::listen(PersonJoined::class, function (PersonJoined $e): void {
            $u = User::query()->findOrFail($e->user);
            Agent::query()->whereNull('user_id')->whereHas('person', fn ($q) => $q->where('email', $u->email))->update(['user_id' => $u->id]);
        });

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
