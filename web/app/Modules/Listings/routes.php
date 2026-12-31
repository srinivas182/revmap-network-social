<?php

declare(strict_types=1);

use App\Modules\Listings\AdminListingsController;
use App\Modules\Listings\HelperController;
use App\Modules\Listings\ListingsController;
use App\Modules\Listings\ReportsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:agent,agency,staff,property-manager,seller', 'can-do:listings'])->prefix('listings')->controller(ListingsController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::get('/new', 'create')->middleware(['approved', 'role:agent,agency,staff,property-manager', 'agency-may:listings.by-agency']);
    Route::post('/', 'store')->middleware(['approved', 'role:agent,agency,staff,property-manager', 'agency-may:listings.by-agency']);

    Route::prefix('{id}')->whereNumber(['id', 'media'])->group(function (): void {
        Route::get('/', 'show');
        Route::get('/edit', 'edit');
        Route::put('/', 'update');
        Route::post('/status', 'move')->middleware('approved');
        Route::post('/copy', 'copy')->middleware(['approved', 'role:agent,agency,staff,property-manager', 'agency-may:listings.by-agency', 'throttle:form']);
        Route::post('/draft', 'draft')->middleware('throttle:form');
        Route::post('/improve', 'improve')->middleware('throttle:form');
        Route::post('/photos', 'addPhotos');
        Route::put('/agents', 'agents');
        Route::post('/guide', 'guide');
        Route::delete('/guide', 'dropGuide');
        Route::put('/photos', 'arrangePhotos');
        Route::put('/photos/{media}', 'photo');
        Route::delete('/photos/{media}', 'removePhoto');
        Route::middleware('module:listings.helper')->prefix('helper')->controller(HelperController::class)->group(function (): void {
            Route::get('/', 'show');
            Route::post('/sum', 'sum')->middleware('throttle:form');
            Route::post('/post', 'post')->middleware('throttle:form');
        });
    });
});

Route::post('/report/home/{id}', [ReportsController::class, 'store'])->whereNumber('id')->middleware(['module:listings.reports', 'throttle:form']);

Route::middleware(['auth', 'staff:listings'])->prefix('admin/listings')->group(function (): void {
    Route::get('/', AdminListingsController::class);
    Route::get('/reports', [ReportsController::class, 'index']);
    Route::post('/{id}/decide', [ReportsController::class, 'decide'])->whereNumber('id');
});
