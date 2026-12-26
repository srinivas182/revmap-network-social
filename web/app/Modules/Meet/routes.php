<?php

declare(strict_types=1);

namespace App\Modules\Meet;

use Illuminate\Support\Facades\Route;

Route::controller(DoorController::class)->where(['token' => '[A-Za-z0-9]{40}'])->middleware('throttle:places')->group(function (): void {
    Route::get('/meet/{token}', 'show');
    Route::get('/meet/{token}/join', 'join');
});

Route::middleware(['auth', 'role:agent,agency,staff,property-manager,buyers-agent,seller'])->controller(VideoController::class)->group(function (): void {
    Route::get('/video', 'index');
    Route::put('/video', 'save')->middleware('throttle:form');
});
