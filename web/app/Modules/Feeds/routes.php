<?php

declare(strict_types=1);

use App\Modules\Feeds\AgencyCrmController;
use App\Modules\Feeds\DoorController;
use App\Modules\Feeds\FeedsController;
use App\Modules\Feeds\ReceiveController;
use App\Modules\Feeds\SoldlyController;
use App\Modules\Feeds\SoldlyNewsController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;

// A CRM has no session. Its private address is what proves who it is.
Route::post('/feeds/{token}', ReceiveController::class)->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:machines')->withoutMiddleware(PreventRequestForgery::class);

Route::post('/feeds-door', DoorController::class)->middleware('throttle:machines')->withoutMiddleware(PreventRequestForgery::class);
Route::post('/soldly/news', SoldlyNewsController::class)->middleware('throttle:machines')->withoutMiddleware(PreventRequestForgery::class);

Route::middleware(['auth', 'module:feeds.self-service', 'module:feeds.soldly-connect', 'role:agent,agency,staff,property-manager', 'can-do:crm'])->prefix('crm')->controller(SoldlyController::class)->group(function (): void {
    Route::post('/soldly', 'start')->middleware(['approved', 'throttle:form']);
    Route::get('/soldly/back', 'back')->middleware('approved');
    Route::post('/{id}/sync', 'sync')->whereNumber('id');
    Route::delete('/{id}/soldly', 'leave')->whereNumber('id');
});

Route::middleware(['auth', 'module:feeds.self-service', 'role:agent,agency,staff,property-manager', 'can-do:crm'])->prefix('crm')->controller(AgencyCrmController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::post('/', 'store')->middleware('approved');
    Route::post('/wish', 'wish');
    Route::put('/questions/{id}', 'answer')->whereNumber('id');
    Route::put('/{id}', 'switch')->whereNumber('id')->middleware('approved');
    Route::put('/{id}/address', 'address')->whereNumber('id')->middleware(['approved', 'throttle:form']);
    Route::put('/{id}/ftp', 'ftp')->whereNumber('id')->middleware(['approved', 'throttle:form']);
    Route::post('/{id}/held', 'decide')->whereNumber('id')->middleware('throttle:form');
    Route::post('/{id}/box', 'box')->whereNumber('id')->middleware(['approved', 'throttle:form']);
    Route::post('/{id}/upload', 'upload')->whereNumber('id')->middleware(['approved', 'throttle:form']);
    Route::delete('/{id}', 'destroy')->whereNumber('id');
    Route::post('/{id}/email', 'email')->whereNumber('id')->middleware('throttle:form');
    Route::post('/{id}/check', 'check')->whereNumber('id')->middleware('throttle:form');
});

Route::middleware(['auth', 'staff:feeds'])->prefix('admin/feeds')->controller(FeedsController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::post('/', 'store');
    Route::put('/{id}', 'update')->whereNumber('id');
    Route::post('/upload', 'upload');
    Route::post('/items/{id}/again', 'again')->whereNumber('id');
    Route::get('/files/{id}', 'download')->whereUlid('id');
});
