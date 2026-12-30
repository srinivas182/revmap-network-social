<?php

declare(strict_types=1);

namespace App\Modules\Sharing;

use Illuminate\Support\Facades\Route;

Route::get('/s/{token}', [ShareController::class, 'follow'])->where('token', '[A-Za-z0-9]{10}');
Route::get('/shares/picture/{id}', [EarnController::class, 'picture'])->whereNumber('id')->middleware(['signed', 'throttle:places'])->name('share.picture');
Route::get('/shares/reel/{token}', [EarnController::class, 'film'])->where('token', '[A-Za-z0-9]{40}')->middleware(['signed', 'throttle:places'])->name('share.reel');

Route::get('/share-picture.jpg', [InviteController::class, 'plain'])->middleware('throttle:places');
Route::get('/shares/invite/{key}/{shape}', [InviteController::class, 'picture'])->where(['key' => '[a-z]+-[0-9]{1,2}', 'shape' => '[a-z]+'])->middleware(['signed', 'throttle:places'])->name('share.invite');

Route::middleware('auth')->group(function (): void {
    Route::post('/shares', [ShareController::class, 'store'])->middleware('throttle:places');
    Route::get('/shares', [ShareController::class, 'index']);
    Route::get('/shares/table', [ShareController::class, 'table'])->middleware('throttle:form');
    Route::get('/shares/{id}/print', [ShareController::class, 'print'])->whereNumber('id');

    Route::middleware(['module:sharing.top', 'role:agent,agency,staff,property-manager'])->get('/top-sharers', [TopController::class, 'mine']);
    Route::middleware(['module:sharing.top', 'staff:people'])->get('/admin/top-sharers', [TopController::class, 'all']);

    Route::middleware('module:sharing.invites')->prefix('share/invite')->controller(InviteController::class)->group(function (): void {
        Route::get('/', 'index');
        Route::get('/{key}/to/{place}', 'to')->where('key', '[a-z]+-[0-9]{1,2}')->whereIn('place', Networks::ALL)->middleware('throttle:places');
        Route::post('/{key}', 'kit')->where('key', '[a-z]+-[0-9]{1,2}')->middleware('throttle:places');
        Route::post('/{key}/now', 'now')->where('key', '[a-z]+-[0-9]{1,2}')->middleware('throttle:form');
        Route::post('/{key}/write', 'write')->where('key', '[a-z]+-[0-9]{1,2}')->middleware('throttle:form');
    });

    Route::get('/share/canva', CanvaController::class)->middleware(['module:sharing.canva', 'role:agent,agency,staff,property-manager']);

    Route::middleware('module:sharing.earn')->controller(EarnController::class)->group(function (): void {
        Route::get('/share', 'overview');
        Route::get('/share/homes', 'index');
        Route::get('/share/find', 'find')->middleware('throttle:places');
        Route::get('/share/{id}/to/{place}', 'to')->whereNumber('id')->whereIn('place', Networks::ALL)->middleware('throttle:places');
        Route::post('/share/{id}', 'kit')->whereNumber('id')->middleware('throttle:places');
        Route::post('/share/{id}/reel', 'reel')->whereNumber('id')->middleware('throttle:places');
        Route::post('/share/{id}/now', 'now')->whereNumber('id')->middleware('throttle:form');
        Route::post('/share/{id}/write', 'write')->whereNumber('id')->middleware('throttle:form');
    });
});
