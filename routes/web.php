<?php

use App\Modules\Audit\HistoryController;
use App\Modules\Hq\TodayController;
use App\Modules\Identity\Http\InvitationController;
use App\Modules\Identity\Http\PeopleController;
use App\Modules\Identity\Http\TwoStepController;
use App\Modules\Integrations\Http\IntegrationController;
use App\Modules\Settings\Http\SettingsController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::redirect('/', '/login')->name('home');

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
