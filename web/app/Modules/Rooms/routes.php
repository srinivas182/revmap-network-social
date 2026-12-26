<?php

declare(strict_types=1);

namespace App\Modules\Rooms;

use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('rooms')->controller(RoomsController::class)->group(function (): void {
    Route::get('/', 'index');

    Route::prefix('{group}')->whereNumber(['group', 'line', 'person'])->group(function (): void {
        Route::get('/', 'show');
        Route::put('/', 'set')->middleware('throttle:form');
        Route::post('/join', 'join')->middleware('throttle:form');
        Route::post('/leave', 'leave')->middleware('throttle:form');
        Route::put('/silent', 'silent')->middleware('throttle:form');
        Route::get('/news', 'news')->middleware('throttle:chat-news');
        Route::post('/lines', 'send')->middleware('throttle:chat');
        Route::delete('/lines/{line}', 'drop')->middleware('throttle:places');
        Route::put('/lines/{line}/pin', 'pin')->middleware('throttle:places');
        Route::post('/lines/{line}/report', 'report')->middleware('throttle:form');
        Route::put('/people/{person}', 'person')->middleware('throttle:places');
    });
});

Route::middleware(['auth', 'staff:support'])->prefix('admin/rooms')->controller(ReportsController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::put('/reports/{line}', 'decide')->whereNumber('line');
    Route::put('/{room}', 'shut')->whereNumber('room');
});
