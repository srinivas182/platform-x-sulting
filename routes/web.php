<?php

use App\Modules\Audit\HistoryController;
use App\Modules\Booking\Http\BookingController;
use App\Modules\Booking\Http\MeetingController;
use App\Modules\Catalogue\Http\CatalogueController;
use App\Modules\Checks\Http\CheckAdminController;
use App\Modules\Checks\Http\CheckController;
use App\Modules\Crm\Http\ClientController;
use App\Modules\Crm\Http\LeadController;
use App\Modules\Crm\Http\TransferController;
use App\Modules\Enquiries\Http\EnquiryController;
use App\Modules\Enquiries\Http\RememberSource;
use App\Modules\Hq\TodayController;
use App\Modules\Identity\Http\InvitationController;
use App\Modules\Identity\Http\PeopleController;
use App\Modules\Identity\Http\TwoStepController;
use App\Modules\Integrations\Http\IntegrationController;
use App\Modules\Settings\Http\SettingsController;
use App\Modules\Website\Http\LibraryController;
use App\Modules\Website\Http\PageController;
use App\Modules\Website\Http\SiteController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware(RememberSource::class)->group(function (): void {
    Route::get('/', [SiteController::class, 'page'])->name('home');
    Route::get('services', [SiteController::class, 'services']);
    Route::get('services/{slug}', [SiteController::class, 'service']);
    Route::get('sectors', [SiteController::class, 'sectors']);
    Route::get('sectors/{slug}', [SiteController::class, 'sector']);
    Route::get('insights', [SiteController::class, 'insights']);
    Route::get('insights/{slug}', [SiteController::class, 'article']);
    Route::get('checks', [CheckController::class, 'index'])->name('checks');
    Route::get('checks/{slug}', [CheckController::class, 'show']);
    Route::get('book', [BookingController::class, 'show'])->name('book');
    Route::get('results/{token}', [CheckController::class, 'result'])->name('result');
    Route::get('contact', [SiteController::class, 'contact']);
});
Route::post('enquiry', [EnquiryController::class, 'store'])->middleware('throttle:forms');
Route::post('checks/{slug}', [CheckController::class, 'finish'])->middleware('throttle:checks');
Route::post('checks/{slug}/reached', [CheckController::class, 'reached'])->middleware('throttle:steps');
Route::post('results/{token}', [CheckController::class, 'claim'])->middleware('throttle:forms');
Route::get('results/{token}/report.pdf', [CheckController::class, 'report'])->middleware('throttle:checks');
Route::post('book', [BookingController::class, 'store'])->middleware('throttle:forms');
Route::get('bookings/{token}', [BookingController::class, 'manage'])->name('booking');
Route::post('bookings/{token}/move', [BookingController::class, 'move'])->middleware('throttle:forms');
Route::post('bookings/{token}/cancel', [BookingController::class, 'cancel'])->middleware('throttle:forms');
Route::get('bookings/{token}/meeting.ics', [BookingController::class, 'calendar']);
Route::get('sitemap.xml', [SiteController::class, 'sitemap']);
Route::get('robots.txt', [SiteController::class, 'robots']);

Route::middleware(['guest', 'throttle:20,1'])->group(function (): void {
    Route::get('invitation/{token}', [InvitationController::class, 'show'])->name('invitation.show');
    Route::post('invitation/{token}', [InvitationController::class, 'accept'])->name('invitation.accept');
});

Route::middleware(['auth', 'password.confirm'])->group(function (): void {
    Route::get('two-step', [TwoStepController::class, 'show'])->name('two-step.setup');
    Route::post('two-step', [TwoStepController::class, 'confirm'])->middleware('throttle:6,1')->name('two-step.confirm');
    Route::post('two-step/codes', [TwoStepController::class, 'newCodes'])->name('two-step.codes');
});

Route::middleware(['auth', 'staff'])->prefix('hq')->name('hq.')->group(function (): void {
    Route::get('/', TodayController::class)->middleware('allow:hq.access')->name('today');
    Route::get('account', fn () => Inertia::render('hq/account'))->middleware('allow:hq.access')->name('account');

    Route::middleware('allow:people.manage')->group(function (): void {
        Route::get('people', [PeopleController::class, 'index'])->name('people');
        Route::post('people/invite', [PeopleController::class, 'invite'])->middleware('throttle:30,1')->name('people.invite');
        Route::put('people/{user}', [PeopleController::class, 'update'])->name('people.update');
        Route::post('people/{user}/suspend', [PeopleController::class, 'suspend'])->name('people.suspend');
        Route::post('people/{user}/restore', [PeopleController::class, 'restore'])->name('people.restore');
        Route::post('invitations/{invitation}/resend', [PeopleController::class, 'resend'])->middleware('throttle:30,1')->name('invitations.resend');
        Route::delete('invitations/{invitation}', [PeopleController::class, 'withdraw'])->name('invitations.withdraw');
    });

    Route::middleware('allow:leads.view')->group(function (): void {
        Route::get('leads', [LeadController::class, 'index'])->name('leads');
        Route::get('leads/{lead}', [LeadController::class, 'show'])->name('leads.show');
        Route::get('files/{activity}', [LeadController::class, 'file'])->name('files');
        Route::get('clients', [ClientController::class, 'index'])->name('clients');
        Route::get('clients/companies/{company}', [ClientController::class, 'company'])->name('companies.show');
        Route::get('clients/people/{person}', [ClientController::class, 'person'])->name('people-list.show');
    });
    Route::middleware('allow:leads.edit')->group(function (): void {
        Route::post('leads', [LeadController::class, 'store'])->name('leads.store');
        Route::put('leads/{lead}', [LeadController::class, 'update'])->name('leads.update');
        Route::put('leads/{lead}/stage', [LeadController::class, 'stage'])->name('leads.stage');
        Route::post('leads/{lead}/log', [LeadController::class, 'log'])->name('leads.log');
        Route::post('leads/{lead}/tasks', [LeadController::class, 'task'])->name('leads.task');
        Route::post('leads/{lead}/files', [LeadController::class, 'upload'])->name('leads.upload');
        Route::put('tasks/{activity}', [LeadController::class, 'done'])->name('tasks.done');
        Route::put('clients/companies/{company}', [ClientController::class, 'saveCompany'])->name('companies.save');
        Route::put('clients/people/{person}', [ClientController::class, 'savePerson'])->name('people-list.save');
        Route::get('duplicates', [ClientController::class, 'duplicates'])->name('duplicates');
        Route::post('duplicates/merge', [ClientController::class, 'merge'])->name('duplicates.merge');
        Route::post('duplicates/different', [ClientController::class, 'different'])->name('duplicates.different');
        Route::post('duplicates/{id}/undo', [ClientController::class, 'undo'])->whereNumber('id')->name('duplicates.undo');
    });
    Route::middleware('allow:leads.transfer')->group(function (): void {
        Route::get('transfer', [TransferController::class, 'index'])->name('transfer');
        Route::post('transfer/preview', [TransferController::class, 'preview'])->name('transfer.preview');
        Route::post('transfer/import', [TransferController::class, 'import'])->name('transfer.import');
        Route::get('transfer/export', [TransferController::class, 'export'])->name('transfer.export');
    });

    Route::middleware('allow:meetings.view')->group(function (): void {
        Route::get('meetings', [MeetingController::class, 'index'])->name('meetings');
        Route::put('meetings/{booking}', [MeetingController::class, 'outcome'])->name('meetings.outcome');
        Route::post('meetings/{booking}/cancel', [MeetingController::class, 'cancel'])->name('meetings.cancel');
        Route::get('meeting-times/{user?}', [MeetingController::class, 'times'])->name('times');
        Route::put('meeting-times/{user}', [MeetingController::class, 'saveTimes'])->name('times.save');
    });

    Route::middleware('allow:content.view')->group(function (): void {
        Route::get('website', [PageController::class, 'index'])->name('website');
        Route::get('website/{page}/preview', [PageController::class, 'preview'])->name('website.preview');
        Route::get('library', [LibraryController::class, 'index'])->name('library');
    });
    Route::middleware('allow:content.edit')->group(function (): void {
        Route::post('website', [PageController::class, 'create'])->name('website.create');
        Route::get('website/{page}', [PageController::class, 'edit'])->name('website.edit');
        Route::put('website/{page}', [PageController::class, 'save'])->name('website.save');
        Route::post('website/{page}/review', [PageController::class, 'askReview'])->name('website.review');
        Route::post('website/{page}/restore/{version}', [PageController::class, 'restore'])->name('website.restore');
        Route::post('library', [LibraryController::class, 'create'])->name('library.create');
        Route::get('library/{article}', [LibraryController::class, 'edit'])->name('library.edit');
        Route::put('library/{article}', [LibraryController::class, 'update'])->name('library.update');
    });
    Route::middleware('allow:content.publish')->group(function (): void {
        Route::post('website/{page}/publish', [PageController::class, 'publish'])->name('website.publish');
        Route::delete('website/{page}/schedule', [PageController::class, 'unschedule'])->name('website.unschedule');
        Route::delete('website/{page}', [PageController::class, 'destroy'])->name('website.destroy');
        Route::post('library/{article}/publish', [LibraryController::class, 'publish'])->name('library.publish');
        Route::post('library/{article}/unpublish', [LibraryController::class, 'unpublish'])->name('library.unpublish');
    });
    Route::get('checks', [CheckAdminController::class, 'index'])->middleware('allow:catalogue.view')->name('checks');
    Route::middleware('allow:checks.edit')->group(function (): void {
        Route::get('checks/{check}', [CheckAdminController::class, 'edit'])->name('checks.edit');
        Route::put('checks/{check}', [CheckAdminController::class, 'save'])->name('checks.save');
        Route::post('checks/{check}/try', [CheckAdminController::class, 'try'])->name('checks.try');
    });
    Route::post('checks/{check}/approve', [CheckAdminController::class, 'approve'])->middleware('allow:checks.approve')->name('checks.approve');
    Route::get('services', [CatalogueController::class, 'index'])->middleware('allow:catalogue.view')->name('services');
    Route::middleware('allow:catalogue.edit')->group(function (): void {
        Route::put('services/{service}', [CatalogueController::class, 'update'])->name('services.update');
        Route::post('services/{service}/live', [CatalogueController::class, 'live'])->name('services.live');
        Route::post('partners', [CatalogueController::class, 'savePartner'])->name('partners.create');
        Route::put('partners/{partner}', [CatalogueController::class, 'savePartner'])->name('partners.update');
    });

    Route::get('settings', [SettingsController::class, 'index'])->middleware('allow:settings.view')->name('settings');
    Route::put('settings/{key}', [SettingsController::class, 'update'])->middleware('allow:settings.edit')->name('settings.update');

    Route::middleware(['allow:integrations.manage'])->group(function (): void {
        Route::get('integrations', [IntegrationController::class, 'index'])->name('integrations');
        Route::put('integrations/{provider}', [IntegrationController::class, 'save'])->middleware('throttle:10,1')->name('integrations.save');
        Route::post('integrations/{provider}/test', [IntegrationController::class, 'test'])->middleware('throttle:10,1')->name('integrations.test');
        Route::delete('integrations/{provider}', [IntegrationController::class, 'disconnect'])->name('integrations.disconnect');
    });

    Route::middleware('allow:history.view,history.money')->group(function (): void {
        Route::get('history', [HistoryController::class, 'index'])->name('history');
        Route::get('history/export', [HistoryController::class, 'export'])->middleware('throttle:10,1')->name('history.export');
    });
});

// Pages made in HQ. Last, so they can never take the address of something above.
Route::get('{slug}', [SiteController::class, 'page'])->where('slug', '(?!home$)[a-z0-9-]+')->middleware(RememberSource::class)->name('site.page');
