<?php

declare(strict_types=1);

use App\Modules\Leads\AskController;
use App\Modules\Leads\AskTypesController;
use App\Modules\Leads\CallsController;
use App\Modules\Leads\LeadsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'staff:pages'])->prefix('admin/enquiry-types')->controller(AskTypesController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::put('/', 'save');
});

Route::middleware('module:leads.on')->group(function (): void {
    Route::get('/ask/{kind}/{id}', [AskController::class, 'show'])->whereIn('kind', ['home', 'agent', 'advert'])->whereNumber('id')->middleware('throttle:form');
    Route::post('/ask/{kind}/{id}', [AskController::class, 'store'])->whereIn('kind', ['home', 'agent', 'advert'])->whereNumber('id')->middleware('throttle:form');

    Route::middleware(['auth', 'role:agent,agency,staff,property-manager,buyers-agent,advertiser,seller', 'can-do:leads'])->prefix('enquiries')->controller(LeadsController::class)->group(function (): void {
        Route::get('/', 'enquiries');
        Route::get('/{id}', 'show')->whereNumber('id');
        Route::post('/{id}/lead', 'turn')->whereNumber('id');
    });
    Route::middleware(['auth', 'role:agent,agency,staff,property-manager,buyers-agent,advertiser,seller', 'can-do:leads'])->prefix('leads')->controller(LeadsController::class)->group(function (): void {
        Route::get('/', 'index');
        Route::post('/', 'store')->middleware(['agency-may:leads.by-agency', 'throttle:form']);
        Route::put('/stages', 'stages');
        Route::middleware('module:leads.calls')->controller(CallsController::class)->group(function (): void {
            Route::get('/calls', 'index');
            Route::post('/{id}/called', 'called')->whereNumber('id');
        });
        Route::get('/{id}', 'show')->whereNumber('id');
        Route::put('/{id}/stage', 'move')->whereNumber('id');
        Route::post('/{id}/note', 'note')->whereNumber('id');
        Route::post('/{id}/email', 'email')->whereNumber('id')->middleware('throttle:form');
        Route::put('/{id}/reminder', 'remind')->whereNumber('id');
        Route::put('/{id}/agent', 'assign')->whereNumber('id');
        Route::post('/{id}/ai', 'ai')->whereNumber('id')->middleware('throttle:form');
    });
});
