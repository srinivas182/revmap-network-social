<?php

declare(strict_types=1);

namespace App\Modules\Social;

use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('social')->controller(SocialController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::get('/connect/{door}', 'connect')->whereIn('door', ['meta', 'linkedin'])->middleware('throttle:form');
    Route::get('/back/{door}', 'back')->whereIn('door', ['meta', 'linkedin'])->middleware('throttle:form');
    Route::get('/state', 'state')->middleware('throttle:places');
    Route::delete('/{id}', 'drop')->whereNumber('id')->middleware('throttle:form');
});
