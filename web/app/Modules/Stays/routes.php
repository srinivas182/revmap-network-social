<?php

declare(strict_types=1);

use App\Modules\Stays\AdminController;
use App\Modules\Stays\AfterController;
use App\Modules\Stays\CalendarController;
use App\Modules\Stays\FeesController;
use App\Modules\Stays\GuestsController;
use App\Modules\Stays\HelpController;
use App\Modules\Stays\HostController;
use App\Modules\Stays\PricesController;
use App\Modules\Stays\QuestionsController;
use App\Modules\Stays\ReviewsController;
use App\Modules\Stays\SearchController;
use App\Modules\Stays\StayController;
use App\Modules\Stays\TripsController;
use Illuminate\Support\Facades\Route;

Route::middleware('module:module.stays')->controller(StayController::class)->group(function (): void {
    Route::get('/stays', SearchController::class)->middleware('throttle:places');
    Route::post('/stays/words', [HelpController::class, 'words'])->middleware('throttle:places');
    Route::get('/stays/calendar/{key}.ics', [CalendarController::class, 'file'])->where('key', '[A-Za-z0-9]{40}')->middleware('throttle:places');
    Route::get('/trips/in', [TripsController::class, 'in'])->middleware('throttle:places');
    Route::get('/trips/new', [TripsController::class, 'start'])->middleware('throttle:places');
    Route::get('/stays/{slug}', 'show')->where('slug', '[a-z0-9-]{1,120}');
    Route::post('/stays/{id}/ask', [QuestionsController::class, 'ask'])->whereNumber('id')->middleware('throttle:form');
    Route::post('/report/stay/{id}', 'report')->whereNumber('id')->middleware('throttle:form');
});

Route::middleware(['auth', 'module:module.stays'])->group(function (): void {
    Route::get('/trips', [TripsController::class, 'index'])->middleware('role:guest');
    Route::prefix('trips')->whereNumber('id')->controller(TripsController::class)->group(function (): void {
        Route::post('/', 'store')->middleware('throttle:form');
        Route::get('/{id}', 'show');
        Route::get('/{id}/back', 'back')->middleware('throttle:places');
        Route::get('/{id}/calendar.ics', 'file');
        Route::post('/{id}/cancel', 'cancel')->middleware('throttle:form');
        Route::post('/{id}/longer', 'longer')->middleware('throttle:form');
        Route::post('/{id}/pay', 'pay')->middleware('throttle:form');
        Route::controller(AfterController::class)->group(function (): void {
            Route::get('/{id}/price', 'price')->middleware('throttle:places');
            Route::post('/{id}/wish', 'wish')->middleware('throttle:form');
            Route::post('/{id}/wish/{wish}/back', 'takeBack')->whereNumber('wish')->middleware('throttle:form');
            Route::post('/{id}/problem', 'problem')->middleware('throttle:form');
            Route::post('/{id}/there', 'there')->middleware('throttle:form');
        });
        Route::post('/{id}/review', [ReviewsController::class, 'guest'])->middleware('throttle:form');
    });
    Route::post('/report/stay-review/{id}', [ReviewsController::class, 'report'])->whereNumber('id')->middleware('throttle:form');

    Route::middleware('role:host')->prefix('host')->controller(HostController::class)->group(function (): void {
        Route::get('/', 'index');
        Route::post('/stays', 'store')->middleware('throttle:form');
        Route::controller(GuestsController::class)->whereNumber('id')->group(function (): void {
            Route::get('/guests', 'index');
            Route::post('/guests/stripe', 'stripe')->middleware('throttle:form');
            Route::post('/guests/{id}', 'answer')->middleware('throttle:form');
            Route::post('/guests/{id}/cancel', 'cancel')->middleware('throttle:form');
            Route::post('/guests/{id}/back', 'back')->middleware('throttle:form');
            Route::post('/guests/{id}/solved', [AfterController::class, 'solved'])->middleware('throttle:form');
            Route::post('/guests/{id}/missed', [AfterController::class, 'missed'])->middleware('throttle:form');
            Route::post('/wishes/{id}', [AfterController::class, 'answer'])->middleware('throttle:form');
            Route::put('/stays/{id}/guide', 'guide')->middleware('throttle:form');
            Route::post('/guests/{id}/review', [ReviewsController::class, 'owner'])->middleware('throttle:form');
            Route::post('/reviews/{id}/answer', [ReviewsController::class, 'answer'])->middleware('throttle:form');
        });
        Route::get('/questions', [QuestionsController::class, 'index']);
        Route::post('/questions/{id}', [QuestionsController::class, 'answer'])->whereNumber('id')->middleware('throttle:form');
        Route::delete('/questions/{id}', [QuestionsController::class, 'close'])->whereNumber('id')->middleware('throttle:form');
        Route::get('/numbers', [HelpController::class, 'numbers']);
        Route::post('/stays/{id}/draft', [HelpController::class, 'draft'])->whereNumber('id')->middleware('throttle:form');
        Route::post('/stays/{id}/improve', [HelpController::class, 'improve'])->whereNumber('id')->middleware('throttle:form');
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

    Route::middleware('staff:money')->prefix('admin/stays/prices')->controller(PricesController::class)->group(function (): void {
        Route::get('/', 'index');
        Route::put('/', 'save')->middleware('recent');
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
