<?php

use App\Modules\Api\Http\ApiController;
use App\Modules\Api\Http\WithKey;
use Illuminate\Support\Facades\Route;

/** For other systems. A change that breaks them goes into a new version, and version 1 stays. */
Route::prefix('v1')->group(function (): void {
    Route::get('openapi.json', [ApiController::class, 'description'])->middleware('throttle:30,1');
    Route::get('/', [ApiController::class, 'about'])->middleware(WithKey::class);
    Route::middleware(WithKey::class.':leads.read')->group(function (): void {
        Route::get('leads', [ApiController::class, 'leads']);
        Route::get('leads/{reference}', [ApiController::class, 'lead']);
    });
    Route::post('leads', [ApiController::class, 'addLead'])->middleware(WithKey::class.':leads.write');
    Route::middleware(WithKey::class.':clients.read')->group(function (): void {
        Route::get('people', [ApiController::class, 'people']);
        Route::get('companies', [ApiController::class, 'companies']);
    });
    Route::middleware(WithKey::class.':invoices.read')->group(function (): void {
        Route::get('invoices', [ApiController::class, 'invoices']);
        Route::get('invoices/{number}', [ApiController::class, 'invoice']);
    });
});
