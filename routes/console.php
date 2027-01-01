<?php

use App\Models\User;
use App\Modules\Api\Deliver;
use App\Modules\Api\Models\Delivery;
use App\Modules\Assistant\Models\Chat;
use App\Modules\Billing\ConfirmPayment;
use App\Modules\Billing\Invoicing;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Proposal;
use App\Modules\Billing\Models\ProposalTemplate;
use App\Modules\Booking\BookingMail;
use App\Modules\Booking\CalendarReader;
use App\Modules\Booking\Models\Booking;
use App\Modules\Booking\Models\Host;
use App\Modules\Campaigns\Sender;
use App\Modules\Catalogue\Models\Sector;
use App\Modules\Catalogue\Models\Service;
use App\Modules\Checks\Definition;
use App\Modules\Checks\Models\Check;
use App\Modules\Checks\Models\CheckResult;
use App\Modules\Commissions\Review;
use App\Modules\Commissions\WorkPayment;
use App\Modules\Crm\LeadAlertMail;
use App\Modules\Crm\Needs;
use App\Modules\Crm\WorkingTime;
use App\Modules\Engagements\Models\Template;
use App\Modules\Files\Scanner;
use App\Modules\Health\Beat;
use App\Modules\Health\Export;
use App\Modules\Health\Health;
use App\Modules\Health\HealthMail;
use App\Modules\Identity\Models\Invitation;
use App\Modules\Identity\Role;
use App\Modules\Identity\Services\InvitePerson;
use App\Modules\Privacy\Eraser;
use App\Modules\Privacy\Found;
use App\Modules\Privacy\Models\PrivacyRequest;
use App\Modules\Reports\Http\ReportController;
use App\Modules\Reports\Models\ReportMail;
use App\Modules\Reports\ReportMailer;
use App\Modules\Settings\Models\SettingValue;
use App\Modules\Settings\Settings;
use App\Modules\Sharing\Models\Card;
use App\Modules\Website\Blocks;
use App\Modules\Website\Models\Page;
use App\Modules\Workflows\Runner;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Loads unapproved sample terms from a private JSON file: {"affiliate.rate": 10}. Money is in rand. */
Artisan::command('settings:import {file}', function (Settings $settings, string $file): int {
    $values = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    foreach ($values as $key => $value) {
        if ($settings->row($key) === null) {
            SettingValue::create(['key' => $key, 'value' => $settings->definition($key)->store($value), 'starts_at' => now(), 'reason' => 'Sample, waiting for approval', 'created_at' => now()]);
            $this->line("Loaded {$key}");
        }
    }

    return 0;
})->purpose('Load sample business terms that HQ must approve');

/** The first administrator. Everyone else is invited from HQ. */
Artisan::command('hq:first-admin {name} {email}', function (string $name, string $email): int {
    if (User::query()->whereJsonContains('roles', Role::Admin->value)->exists()) {
        $this->error('There is already an administrator. Invite people from HQ instead.');

        return 1;
    }
    $token = Str::random(48);
    $system = User::query()->firstOrCreate(['email' => 'system@localhost'], ['name' => 'System', 'password' => Str::random(64), 'roles' => [], 'suspended_at' => now()]);
    Invitation::create(['name' => $name, 'email' => mb_strtolower($email), 'roles' => [Role::Admin->value], 'token_hash' => hash('sha256', $token), 'invited_by' => $system->id, 'expires_at' => now()->addDays(InvitePerson::DAYS)]);
    $this->info('Open this link to finish: '.route('invitation.show', $token));

    return 0;
})->purpose('Create a link for the first administrator');

/** Loads the starting services, sectors and draft pages. Safe to run again: it never overwrites your changes. */
Artisan::command('site:install', function (): int {
    foreach (require database_path('content/services.php') as $n => $row) {
        Service::query()->firstOrCreate(['code' => $row['code']], [...$row, 'position' => $n + 1]);
    }
    foreach (require database_path('content/sectors.php') as $n => $row) {
        Sector::query()->firstOrCreate(['slug' => $row['slug']], [...$row, 'position' => $n + 1, 'is_public' => empty($row['content']['hidden'])]);
    }
    foreach (require database_path('content/checks.php') as $code => $definition) {
        $service = Service::query()->where('code', $code)->firstOrFail();
        Check::query()->firstOrCreate(['service_id' => $service->id], ['slug' => Str::slug($service->check_name), 'name' => $service->check_name, 'definition' => Definition::clean($definition)]);
    }
    $words = require database_path('content/proposals.php');
    ProposalTemplate::query()->firstOrCreate(['service_id' => null], ['name' => 'General work', 'content' => $words['general'], 'terms' => $words['terms']]);
    foreach (Service::query()->get() as $s) {
        ProposalTemplate::query()->firstOrCreate(['service_id' => $s->id], ['name' => $s->first_step, 'terms' => $words['terms'], 'content' => ['summary' => $s->summary, 'scope' => $s->content['gets'], 'exclusions' => $s->content['not'], 'assumptions' => $words['general']['assumptions'], 'timeline' => $s->content['steps']]]);
    }
    $plans = require database_path('content/work-plans.php');
    Template::query()->firstOrCreate(['service_id' => null], ['name' => 'General work', 'items' => $plans['all']]);
    foreach (Service::query()->get() as $s) {
        Template::query()->firstOrCreate(['service_id' => $s->id], ['name' => $s->first_step, 'items' => [...$plans['all'], ...($plans[$s->code] ?? [])]]);
    }
    if (Card::query()->doesntExist()) {
        foreach (require database_path('content/share-cards.php') as $n => $c) {
            Card::create([...collect($c)->except(['code', 'sector'])->all(), 'service_id' => isset($c['code']) ? Service::query()->where('code', $c['code'])->value('id') : null, 'sector_id' => isset($c['sector']) ? Sector::query()->where('slug', $c['sector'])->value('id') : null, 'position' => $n]);
        }
    }
    foreach (require database_path('content/pages.php') as [$slug, $name, $title, $description, $blocks]) {
        Page::query()->firstOrCreate(['slug' => $slug], ['name' => $name, 'title' => $title, 'description' => $description, 'blocks' => Blocks::clean($blocks)]);
    }
    $this->info(Service::query()->count().' services, '.Sector::query()->count().' sectors and '.Page::query()->count().' pages are ready.');

    return 0;
})->purpose('Load the starting services, sectors and draft pages');

/** Deletes check answers nobody claimed. */
Schedule::command('model:prune', ['--model' => [CheckResult::class]])->daily();

/** Reminds people a day and an hour before. Each reminder is marked first, so it can never be sent twice. */
Artisan::command('bookings:remind', function (): int {
    foreach (['reminded_day_at' => 24 * 60, 'reminded_hour_at' => 60] as $column => $minutes) {
        // Someone who books late does not need the earlier reminder as well.
        $due = Booking::query()->with('enquiry')->where('status', 'booked')->whereNull($column)->whereBetween('starts_at', [now(), now()->addMinutes($minutes)])->whereRaw("updated_at < starts_at - interval '{$minutes} minutes'")->get();
        foreach ($due as $b) {
            if (Booking::query()->whereKey($b->id)->whereNull($column)->toBase()->update([$column => now()])) {
                Mail::to($b->enquiry->email)->queue(new BookingMail($b->id, 'reminder'));
            }
        }
    }

    return 0;
})->purpose('Send meeting reminders');
Schedule::command('bookings:remind')->everyFiveMinutes()->withoutOverlapping();

Artisan::command('calendars:read', function (CalendarReader $reader): int {
    Host::query()->where('active', true)->whereNotNull('calendar_url')->each(fn (Host $h) => $reader->read($h));

    return 0;
})->purpose('Read busy times from linked calendars');
Schedule::command('calendars:read')->everyTenMinutes()->withoutOverlapping();

/** Tells the owner after one working hour and the administrators after four. Each message goes once. */
Artisan::command('leads:alert', function (Needs $needs): int {
    $admins = User::query()->whereNull('suspended_at')->whereJsonContains('roles', Role::Admin->value)->pluck('email');
    foreach ($needs->waiting()->with('owner')->whereNull('escalated_at')->get() as $lead) {
        $waited = WorkingTime::minutes($lead->created_at, now());
        if ($waited >= 240) {
            $lead->update(['escalated_at' => now(), 'alerted_at' => $lead->alerted_at ?? now()]);
            $admins->each(fn (string $to) => Mail::to($to)->queue(new LeadAlertMail($lead->id, $lead->reference, true)));
        } elseif ($waited >= 60 && $lead->alerted_at === null) {
            $lead->update(['alerted_at' => now()]);
            $sales = $lead->owner ? collect([$lead->owner->email]) : User::query()->whereNull('suspended_at')->whereJsonContains('roles', Role::Sales->value)->pluck('email');
            ($sales->isEmpty() ? $admins : $sales)->each(fn (string $to) => Mail::to($to)->queue(new LeadAlertMail($lead->id, $lead->reference, false)));
        }
    }

    return 0;
})->purpose('Tell people about hot leads that are waiting');
Schedule::command('leads:alert')->everyTenMinutes()->withoutOverlapping();

/** Sends invoices whose day has come and closes proposals that ran out. */
Artisan::command('billing:daily', function (Invoicing $invoicing): int {
    $today = now('Africa/Johannesburg')->toDateString();
    if ($invoicing->missing() === null) {
        Invoice::query()->whereNull('number')->whereNotNull('send_on')->where('send_on', '<=', $today)->each(fn (Invoice $i) => $invoicing->issue($i));
    }
    Proposal::query()->where('status', 'sent')->where('valid_until', '<', $today)->update(['status' => 'expired']);

    return 0;
})->purpose('Send due invoices and close old proposals');
Schedule::command('billing:daily')->dailyAt('06:10')->timezone('Africa/Johannesburg')->withoutOverlapping();

/** Asks Paystack about payments we never heard back on, in case a notice was lost. */
Artisan::command('payments:check', function (): int {
    Payment::query()->where('method', 'card')->where('status', 'started')->whereBetween('created_at', [now()->subDays(2), now()->subMinutes(10)])->each(fn (Payment $p) => ConfirmPayment::dispatch($p->reference));

    return 0;
})->purpose('Check online payments that are still open');
Schedule::command('payments:check')->everyThirtyMinutes()->withoutOverlapping();

/** Opens commission whose waiting time is over, and works through any payment that was missed. */
Artisan::command('commissions:daily', function (Review $review): int {
    Payment::query()->where('status', 'cleared')->whereNotIn('id', DB::table('commission_runs')->select('payment_id'))->orderBy('cleared_at')->orderBy('id')->each(fn (Payment $p) => WorkPayment::dispatch($p->id));
    $review->release();

    return 0;
})->purpose('Open commission for approval and catch missed payments');
Schedule::command('commissions:daily')->hourly()->withoutOverlapping();

/** Sends what is planned and takes workflows further. */
Artisan::command('messages:tick', function (Sender $sender, Runner $runner): int {
    $sender->tick();
    $runner->tick();

    return 0;
})->purpose('Start planned campaigns and continue workflows');
Schedule::command('messages:tick')->everyMinute()->withoutOverlapping();

/** Sends each report on its day, only to people who may still see it. */
Artisan::command('reports:send', function (): int {
    foreach (ReportMail::query()->with('user')->where('next_on', '<=', now('Africa/Johannesburg')->toDateString())->get() as $r) {
        if ($r->user->suspended_at === null && in_array($r->view, ReportController::views($r->user), true)) {
            Mail::to($r->user->email)->queue(new ReportMailer($r->user_id, $r->view, $r->every));
            $r->update(['next_on' => ReportController::next($r->every)->toDateString()]);
        } else {
            $r->delete();
        }
    }

    return 0;
})->purpose('Email the reports people asked for');
Schedule::command('reports:send')->dailyAt('05:00')->withoutOverlapping();

/** Talks with the assistant are kept for the agreed time and then deleted. */
Artisan::command('assistant:clean', function (Settings $settings): int {
    Chat::query()->where('updated_at', '<', now()->subDays((int) $settings->get('assistant.keep_days')))->delete();

    return 0;
})->purpose('Delete old talks with the assistant');
Schedule::command('assistant:clean')->daily();

/** Two signs of life. Health turns red when either one stops. */
Schedule::call(function (): void {
    Cache::put('beat:schedule', now()->getTimestamp(), now()->addDay());
    Beat::dispatch();
})->everyMinute()->name('beat');

/** Tells the administrators once about each new problem, and again after 12 hours. */
Artisan::command('health:watch', function (Health $health): int {
    $bad = array_filter($health->all(), fn (array $c): bool => $c['state'] === 'bad' || in_array($c['id'], ['failed', 'signin', 'errors', 'speed'], true) && $c['state'] !== 'good');
    $new = array_values(array_filter($bad, fn (array $c): bool => Cache::add("told:{$c['id']}", 1, now()->addHours(12))));
    if ($new !== []) {
        foreach (User::query()->whereNull('suspended_at')->whereJsonContains('roles', Role::Admin->value)->pluck('email') as $to) {
            rescue(fn () => Mail::to($to)->send(new HealthMail(array_map(fn (array $c): string => "{$c['label']}: {$c['text']}", $new))));
        }
    }

    return 0;
})->purpose('Tell administrators about new problems');
Schedule::command('health:watch')->everyFiveMinutes()->withoutOverlapping();

/** The backup script calls this when a backup, or a test of bringing one back, has worked. */
Artisan::command('backup:note {what=last}', function (string $what): int {
    Cache::forever($what === 'tested' ? 'backup:tested' : 'backup:last', now()->getTimestamp());

    return 0;
})->purpose('Note that a backup or a restore test worked');

/** Deletes what we agreed not to keep: old contacts, old requests, old counts and old copies of the data. */
Artisan::command('privacy:clean', function (Settings $settings, Eraser $eraser): int {
    foreach ($eraser->old((int) $settings->get('privacy.keep_months')) as $id) {
        try {
            $eraser->erase(Found::person($id, null), 'We had not heard from them for the agreed time');
        } catch (ValidationException) {
            // Something is still open. It is tried again tomorrow.
        }
    }
    PrivacyRequest::query()->where('status', '!=', 'open')->where('done_at', '<', now()->subYear())->whereNotNull('email')->update(['name' => Eraser::GONE, 'email' => null, 'details' => null]);
    PrivacyRequest::query()->where('status', 'open')->whereNull('confirmed_at')->whereNull('checked_how')->where('created_at', '<', now()->subDays(PrivacyRequest::DAYS))->delete();
    DB::table('api_repeats')->where('created_at', '<', now()->subDays(2))->delete();
    DB::table('api_deliveries')->where('created_at', '<', now()->subDays(30))->delete();
    DB::table('troubles')->where('day', '<', now()->subDays(90)->toDateString())->delete();
    $disk = Storage::disk('local');
    foreach ($disk->files('exports') as $f) {
        if ($disk->lastModified($f) < now()->subDays(2)->getTimestamp()) {
            $disk->delete($f);
        }
    }

    return 0;
})->purpose('Delete what we agreed not to keep');
Schedule::command('privacy:clean')->dailyAt('02:30')->withoutOverlapping();

Artisan::command('data:export', function (): int {
    Export::dispatchSync();
    $this->info('Ready in storage/app/private/'.Export::ready());

    return 0;
})->purpose('Make one zip with all company data');

/** Messages to other systems that did not arrive, and are due for another try. */
Artisan::command('api:retry', function (): int {
    Delivery::query()->where('status', 'waiting')->whereHas('hook', fn ($q) => $q->whereNull('paused_at'))
        ->where(fn ($q) => $q->where('next_at', '<=', now())->orWhere(fn ($w) => $w->whereNull('next_at')->where('updated_at', '<', now()->subMinutes(10))))
        ->orderBy('id')->limit(500)->pluck('id')->each(fn (int $id) => Deliver::dispatch($id));

    return 0;
})->purpose('Try failed messages to other systems again');
Schedule::command('api:retry')->everyMinute()->withoutOverlapping();

/** Sends the harmless test file that every virus scanner knows, and a clean one. */
Artisan::command('files:test-scanner', function (Scanner $scanner): int {
    $try = function (string $text) use ($scanner): bool {
        $path = (string) tempnam(sys_get_temp_dir(), 'scan');
        file_put_contents($path, $text);
        try {
            return $scanner->safe($path);
        } finally {
            unlink($path);
        }
    };
    // In two parts, so no scanner stops at this file.
    $bad = 'X5O!P%@AP[4\PZX54(P^)7CC)7}$'.'EICAR-STANDARD-ANTIVIRUS-TEST-FILE!$H+H*';
    $ok = $try('A normal plan') && ! $try($bad);
    $ok ? $this->info('The scanner works. It let a clean file through and stopped the test virus.') : $this->error('The scanner does not work as it should.');

    return $ok ? 0 : 1;
})->purpose('Check that the virus scanner really finds viruses');
