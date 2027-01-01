<?php

declare(strict_types=1);

use App\Modules\Stays\AdminController;
use App\Modules\Stays\CalendarController;
use App\Modules\Stays\FeesController;
use App\Modules\Stays\HostController;
use App\Modules\Stays\SearchController;
use App\Modules\Stays\StayController;
use App\Modules\Stays\TripsController;
use Illuminate\Support\Facades\Route;

Route::middleware('module:module.stays')->controller(StayController::class)->group(function (): void {
    Route::get('/stays', SearchController::class)->middleware('throttle:places');
    Route::get('/stays/calendar/{key}.ics', [CalendarController::class, 'file'])->where('key', '[A-Za-z0-9]{40}')->middleware('throttle:places');
    Route::get('/stays/{slug}', 'show')->where('slug', '[a-z0-9-]{1,120}');
    Route::get('/stays/{slug}/go', 'go')->where('slug', '[a-z0-9-]{1,120}')->middleware('throttle:places');
    Route::post('/report/stay/{id}', 'report')->whereNumber('id')->middleware('throttle:form');
});

Route::middleware(['auth', 'module:module.stays'])->group(function (): void {
    Route::get('/trips', TripsController::class)->middleware('role:guest');

    Route::middleware('role:host')->prefix('host')->controller(HostController::class)->group(function (): void {
        Route::get('/', 'index');
        Route::post('/stays', 'store')->middleware('throttle:form');
        Route::get('/fees', [FeesController::class, 'index']);
        Route::post('/stays/{id}/pay', [FeesController::class, 'pay'])->whereNumber('id')->middleware('throttle:form');
        Route::post('/stays/{id}/stop', [FeesController::class, 'stop'])->whereNumber('id')->middleware('throttle:form');
        Route::get('/calendar', [CalendarController::class, 'index']);
        Route::prefix('stays/{id}')->whereNumber(['id', 'calendar'])->controller(CalendarController::class)->group(function (): void {
            Route::post('/nights', 'nights')->middleware('throttle:places');
            Route::post('/calendars', 'connect')->middleware('throttle:form');
            Route::post('/calendars/{calendar}/read', 'again')->middleware('throttle:form');
            Route::delete('/calendars/{calendar}', 'disconnect')->middleware('throttle:form');
        });
        Route::prefix('stays/{id}')->whereNumber(['id', 'photo', 'at'])->group(function (): void {
            Route::get('/', 'edit');
            Route::put('/', 'update')->middleware('throttle:places');
            Route::delete('/', 'destroy')->middleware('throttle:form');
            Route::post('/photos', 'addPhoto')->middleware('throttle:places');
            Route::put('/photos', 'orderPhotos')->middleware('throttle:places');
            Route::delete('/photos/{photo}', 'dropPhoto')->middleware('throttle:places');
            Route::post('/papers', 'addProof')->middleware('throttle:form');
            Route::delete('/papers/{at}', 'dropProof')->middleware('throttle:form');
            Route::post('/send', 'send')->middleware('throttle:form');
            Route::put('/turn', 'turn')->middleware('throttle:form');
            Route::post('/copy', 'copy')->middleware('throttle:form');
        });
    });

    Route::middleware('staff:listings')->prefix('admin/stays')->whereNumber(['id', 'at'])->controller(AdminController::class)->group(function (): void {
        Route::get('/', 'index');
        Route::put('/terms', 'terms');
        Route::post('/reports/{id}', 'reportDone');
        Route::get('/{id}', 'show');
        Route::get('/{id}/papers/{at}', 'paper');
        Route::post('/{id}', 'decide');
    });
});
