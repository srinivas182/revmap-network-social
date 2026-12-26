<?php

declare(strict_types=1);

use App\Modules\Shield\ShieldController;
use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\Route;

// Someone who finds a hole reads here where to tell us.
Route::get('/.well-known/security.txt', fn (Settings $settings) => response(implode("\n", ['Contact: mailto:'.$settings->get('messages.support-email'), 'Contact: '.url('/contact'), 'Expires: '.now()->addMonths(11)->startOfMonth()->toIso8601ZuluString(), 'Preferred-Languages: en', 'Canonical: '.url('/.well-known/security.txt'), '']), 200, ['Content-Type' => 'text/plain; charset=utf-8']));

Route::middleware(['auth', 'staff:security'])->prefix('admin/security')->controller(ShieldController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::post('/alerts/{id}', 'alert')->whereNumber('id');
    Route::post('/practice', 'practice')->middleware('throttle:form');
    Route::get('/plan', 'plan');
    Route::post('/plan', 'start');
    Route::post('/plan/{id}/step', 'step')->whereNumber('id');
    Route::middleware('recent')->group(function (): void {
        Route::post('/stop', 'brake');
        Route::post('/addresses', 'close');
        Route::delete('/addresses', 'open');
        Route::post('/plan/{id}/close', 'finish')->whereNumber('id');
    });
});
