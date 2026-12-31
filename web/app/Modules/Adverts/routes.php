<?php

declare(strict_types=1);

namespace App\Modules\Adverts;

use Illuminate\Support\Facades\Route;

Route::post('/adverts/seen', [AdvertController::class, 'seen'])->middleware('throttle:form');
Route::get('/adverts/{id}/go', [AdvertController::class, 'go'])->whereNumber('id')->middleware('throttle:form');

Route::post('/banners/seen', [BannerController::class, 'seen'])->middleware('throttle:form');
Route::get('/banners/{id}/go', [BannerController::class, 'go'])->whereNumber('id')->middleware('throttle:form');

Route::middleware(['auth', 'staff:adverts'])->prefix('admin/adverts/banners')->controller(AdminBannersController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::post('/', 'store');
    Route::post('/{id}', 'update')->whereNumber('id');
    Route::put('/{id}/on', 'switch')->whereNumber('id');
    Route::put('/{id}/move', 'move')->whereNumber('id');
    Route::delete('/{id}', 'destroy')->whereNumber('id');
});

Route::middleware(['auth', 'staff:adverts'])->prefix('admin/adverts/places')->controller(PlacesController::class)->group(function (): void {
    Route::get('/', 'index');
    // A price is money, so it needs that part of Admin as well.
    Route::put('/', 'price')->middleware(['staff:money', 'recent']);
});

Route::middleware(['auth', 'staff:adverts'])->prefix('admin/adverts')->controller(AdminAdvertsController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::post('/', 'store');
    Route::put('/{id}/pause', 'pause')->whereNumber('id');
    Route::post('/{id}/approve', 'approve')->whereNumber('id');
    Route::post('/{id}/change', 'change')->whereNumber('id');
    Route::post('/{id}/refuse', 'refuse')->whereNumber('id')->middleware('recent');
    Route::post('/pauses', 'pauseMany');
    Route::delete('/pauses/{id}', 'resumeMany')->whereNumber('id');
});

Route::middleware(['auth', 'module:billing.on', 'role:advertiser,early'])->prefix('my-adverts')->controller(MyAdvertsController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::get('/new', 'create');
    Route::post('/', 'store')->middleware(['approved', 'throttle:form']);
    Route::post('/words', 'words')->middleware('throttle:form');
    Route::post('/site', 'site')->middleware('throttle:form');
    Route::post('/near', 'near')->middleware('throttle:places');
    Route::put('/{id}/renew', 'renew')->whereNumber('id')->middleware('throttle:form');
    Route::post('/waits', 'wait')->middleware('throttle:form');
    Route::delete('/waits/{id}', 'leave')->whereNumber('id');
    Route::put('/{id}/quote', 'quote')->whereNumber('id');
    Route::post('/{id}/change', 'change')->whereNumber('id')->middleware('throttle:form');
    Route::put('/{id}/rest', 'rest')->whereNumber('id');
    Route::post('/{id}/pay', 'payAgain')->whereNumber('id')->middleware(['approved', 'throttle:form']);
});
