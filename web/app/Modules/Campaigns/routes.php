<?php

declare(strict_types=1);

namespace App\Modules\Campaigns;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('campaigns')->controller(CampaignsController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::put('/switch', 'switch')->middleware('throttle:places');
    Route::put('/names', 'names')->middleware('throttle:form');
    Route::put('/{campaign}/own', 'own')->where('campaign', '[a-z-]{3,20}')->middleware('throttle:places');
    Route::post('/{campaign}/test', 'test')->where('campaign', '[a-z-]{3,20}')->middleware('throttle:form');
});

Route::middleware('auth')->prefix('campaigns')->controller(FriendsController::class)->group(function (): void {
    Route::post('/friends', 'store')->middleware('throttle:form');
    Route::delete('/friends/{id}', 'drop')->whereNumber('id')->middleware('throttle:places');
    Route::put('/move', 'move')->middleware('throttle:form');
});

Route::prefix('campaigns')->where(['token' => '[A-Za-z0-9]{40}'])->controller(FriendsController::class)->group(function (): void {
    Route::get('/friend/{token}', 'ask')->middleware('throttle:places');
    Route::post('/friend/{token}', 'answer')->middleware('throttle:form');
});

Route::prefix('campaigns')->where(['token' => '[A-Za-z0-9]{40}'])->controller(PublicController::class)->group(function (): void {
    Route::get('/stop/{token}', 'ask')->middleware('throttle:places');
    // The mailbox of the reader presses this one, and it has no session with us. The token is the key.
    Route::post('/stop/{token}', 'stop')->middleware('throttle:places')->withoutMiddleware(PreventRequestForgery::class);
    Route::get('/go/{token}', 'go')->middleware('throttle:places');
    Route::get('/seen/{token}.gif', 'seen')->middleware('throttle:places');
});
