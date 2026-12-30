<?php

declare(strict_types=1);

namespace App\Modules\Offers;

use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'module:module.offers'])->prefix('offers')->controller(OffersController::class)->group(function (): void {
    Route::post('/', 'store')->middleware(['role:agent,agency,staff,seller', 'can-do:offers', 'approved', 'agency-may:offers.by-agency', 'throttle:form']);
    Route::get('/', 'index');
    Route::middleware(['role:agent,agency,staff', 'can-do:offers', 'module:offers.campaigns'])->controller(CampaignsController::class)->group(function (): void {
        Route::get('/campaigns', 'index');
        Route::get('/campaigns/download', 'download')->middleware('throttle:form');
    });
    Route::prefix('setup/{home}')->whereNumber('home')->middleware(['role:agent,agency,staff,seller', 'can-do:offers', 'approved', 'agency-may:offers.by-agency'])->controller(SetupController::class)->group(function (): void {
        Route::get('/', 'show');
        Route::put('/', 'save');
        Route::delete('/', 'drop');
        Route::post('/plan', 'plan')->middleware('throttle:form');
    });
    Route::prefix('{id}')->whereNumber(['id', 'offer', 'at'])->group(function (): void {
        Route::get('/', 'show')->middleware('role:any');
        // A buyer.
        Route::post('/offer', 'offer')->middleware('throttle:form');
        Route::put('/draft', 'draft')->middleware('throttle:60,1');
        Route::post('/register', 'register')->middleware('throttle:form');
        Route::post('/raise', 'raise')->middleware('throttle:form');
        Route::post('/back', 'back')->middleware('throttle:form');
        // The agent or the seller.
        Route::middleware(['role:agent,agency,staff,seller', 'can-do:offers', 'approved', 'throttle:form'])->group(function (): void {
            Route::get('/papers/{offer}/{at}', 'paper');
            Route::get('/record', 'record');
        });
        Route::middleware(['role:agent,agency,staff,seller', 'can-do:offers', 'approved', 'agency-may:offers.by-agency', 'throttle:form'])->group(function (): void {
            Route::post('/propose/{offer}', 'propose');
            Route::post('/progress/{offer}', 'progress');
            Route::post('/code/{offer}', 'code');
            Route::post('/choose/{offer}', 'choose');
            Route::put('/settings', 'settings');
            Route::post('/fell', 'fell');
            Route::post('/finish', 'finish');
            Route::post('/stop', 'stop');
            Route::post('/later', 'later');
            Route::post('/clock', 'clock');
        });
    });
});

Route::middleware(['auth', 'staff:listings'])->prefix('admin/offers')->controller(AdminController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::post('/check/{offer}', 'check')->whereNumber('offer')->middleware('throttle:form');
    Route::put('/states/{state}', 'state')->where('state', '[A-Z]{2,3}')->middleware('recent');
    Route::get('/{id}/record', 'record')->whereNumber('id')->middleware('recent');
});
