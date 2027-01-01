<?php

namespace App\Providers;

use App\Models\User;
use App\Modules\Agents\Models\Agent;
use App\Modules\Audit\Audit;
use App\Modules\Billing\Events\MoneyCleared;
use App\Modules\Billing\Events\MoneyReturned;
use App\Modules\Billing\Events\ProposalAccepted;
use App\Modules\Billing\Models\Payment;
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
use App\Modules\Engagements\Models\Engagement;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Health\Trouble;
use App\Modules\Identity\PersonJoined;
use App\Modules\Integrations\Connection;
use App\Modules\Messaging\MailStory;
use App\Modules\Privacy\Models\PermissionEvent;
use App\Modules\Settings\Settings;
use App\Modules\Sharing\Models\Link;
use App\Modules\Sharing\Referrals;
use App\Modules\Workflows\Fire;
use Illuminate\Auth\Events\Failed;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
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
        // Without this, everyone behind the front server would look like one visitor and share one limit.
        TrustProxies::at(array_values(array_filter(array_map(trim(...), explode(',', (string) config('app.trusted_proxies'))))));
        Person::created(fn (Person $p) => PermissionEvent::watch($p, true));
        Person::updated(fn (Person $p) => PermissionEvent::watch($p, false));
        Event::listen(DiagnosingHealth::class, function (): void {
            DB::select('select 1');
            Cache::store()->get('beat:queue');
        });
        Event::listen(Failed::class, function (Failed $e): void {
            $key = 'wrong:'.sha1(mb_strtolower((string) ($e->credentials['email'] ?? '')));
            Cache::add($key, 0, now()->addHour());
            if (Cache::increment($key) === 10) {
                Trouble::note('signin', 'Ten wrong passwords for one account in an hour');
                Audit::record('Sign-in', 'many tries', 'Someone tried ten wrong passwords for '.($e->user instanceof User ? $e->user->name : 'an address we do not know'));
            }
        });
        Password::defaults(fn () => $this->app->isProduction() ? Password::min(12)->uncompromised() : Password::min(12));
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
            // Links in emails always use our own address, whatever a request claims.
            URL::useOrigin((string) config('app.url'));
        }
        RateLimiter::for('checks', fn (Request $r) => Limit::perMinute(10)->by($r->ip()));
        RateLimiter::for('steps', fn (Request $r) => Limit::perMinute(60)->by($r->ip()));
        RateLimiter::for('chat', fn (Request $r) => [Limit::perMinute(12)->by($r->ip()), Limit::perDay(150)->by($r->ip())]);
        RateLimiter::for('forms', fn (Request $r) => [Limit::perMinute(5)->by($r->ip()), Limit::perDay(40)->by($r->ip())]);

        // The website, checks and bookings all feed one client record.
        Enquiry::created(function (Enquiry $e): void {
            $l = app(Intake::class)->take($e);
            if ($l->wasRecentlyCreated) {
                Fire::at('lead', $l->id, "lead:{$l->id}");
            }
            app(Referrals::class)->contacted($e);
        });
        // Leads that staff or agents add by hand. Website leads start above, once their score is known.
        Lead::created(function (Lead $l): void {
            if (isset($l->source['how'])) {
                Fire::at('lead', $l->id, "lead:{$l->id}");
            }
        });
        Lead::updated(function (Lead $l): void {
            if ($l->wasChanged('stage')) {
                Fire::at('stage', $l->id, "stage:{$l->id}:{$l->stage}:".$l->stage_at->getTimestamp(), $l->stage);
            }
        });
        Engagement::updated(function (Engagement $e): void {
            if ($e->wasChanged('closed_at') && $e->closed_at !== null) {
                Fire::at('closed', $e->lead_id, "closed:{$e->id}:".$e->closed_at->getTimestamp());
            }
        });
        Person::created(fn (Person $p) => Link::forPerson($p));
        CheckResult::created(fn (CheckResult $r) => app(Referrals::class)->checked($r));
        CheckResult::saved(function (CheckResult $r): void {
            if ($r->enquiry_id !== null && $r->wasChanged(['enquiry_id', 'opens'])) {
                if ($r->wasChanged('enquiry_id')) {
                    Fire::at('check', Enquiry::query()->whereKey($r->enquiry_id)->value('lead_id'), "check:{$r->id}");
                }
                Lead::query()->whereHas('enquiries', fn ($q) => $q->whereKey($r->enquiry_id))->get()->each(LeadScore::refresh(...));
            }
        });
        Booking::saved(function (Booking $b): void {
            if ($b->wasRecentlyCreated || $b->wasChanged('status')) {
                app(Intake::class)->booked($b);
                $on = ['booked' => 'booked', 'missed' => 'missed', 'attended' => 'held'][$b->status] ?? null;
                if ($on) {
                    Fire::at($on, Enquiry::query()->whereKey($b->enquiry_id)->value('lead_id'), "{$on}:{$b->id}");
                }
            }
        });

        Event::listen(MessageSent::class, MailStory::class);
        Event::listen(MoneyCleared::class, fn (MoneyCleared $e) => Fire::at('paid', Payment::query()->with('invoice')->find($e->payment)?->invoice->lead_id, "paid:{$e->payment}"));
        Event::listen(ProposalAccepted::class, fn (ProposalAccepted $e) => Fire::at('signed', Proposal::query()->whereKey($e->proposal)->value('lead_id'), "signed:{$e->proposal}"));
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
