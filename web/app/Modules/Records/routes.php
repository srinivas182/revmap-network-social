<?php

declare(strict_types=1);

use App\Modules\Records\HelpersController;
use App\Modules\Records\IntoListingController;
use App\Modules\Records\PaperController;
use App\Modules\Records\RecordsController;
use App\Modules\Records\RoomsController;
use Illuminate\Support\Facades\Route;

// A helper has no account. The link is long, ends, and opens only the rooms that the owner chose.
Route::middleware(['module:module.records', 'throttle:places'])->prefix('property-card/help/{token}')->where(['token' => '[A-Za-z0-9]{40}'])->controller(HelpersController::class)->group(function (): void {
    Route::get('/', 'show');
    Route::get('/photos/{key}', 'photo')->whereUuid('key');
    Route::post('/photos', 'addPhoto');
    Route::delete('/photos/{key}', 'dropPhoto')->whereUuid('key');
    Route::put('/rooms/{room}', 'update')->whereNumber('room');
    Route::post('/things', 'addThing');
});

Route::middleware(['auth', 'module:module.records'])->prefix('property-card')->group(function (): void {
    Route::get('/', [RecordsController::class, 'index']);
    Route::post('/', [RecordsController::class, 'store'])->middleware('throttle:form');
    Route::get('/photos/{key}', [RoomsController::class, 'photo'])->whereUuid('key');
    Route::delete('/photos/{key}', [RoomsController::class, 'dropPhoto'])->whereUuid('key')->middleware('throttle:places');

    Route::prefix('{card}')->whereNumber(['card', 'room', 'thing', 'helper'])->group(function (): void {
        Route::get('/', [RecordsController::class, 'show']);
        Route::put('/', [RecordsController::class, 'update'])->middleware('throttle:places');
        Route::delete('/', [RecordsController::class, 'destroy'])->middleware('throttle:form');
        Route::post('/review', [RecordsController::class, 'review'])->middleware('throttle:form');
        Route::get('/pdf', PaperController::class)->middleware('throttle:form');
        Route::post('/listing', IntoListingController::class)->middleware('throttle:form');
        Route::post('/helpers', [HelpersController::class, 'add'])->middleware('throttle:form');
        Route::delete('/helpers/{helper}', [HelpersController::class, 'end'])->middleware('throttle:form');
        Route::controller(RoomsController::class)->group(function (): void {
            Route::post('/photos', 'addPhoto')->middleware('throttle:places');
            Route::post('/label', 'label')->middleware('throttle:form');
            Route::post('/things', 'addThing')->middleware('throttle:places');
            Route::put('/things/{thing}', 'changeThing')->middleware('throttle:places');
            Route::delete('/things/{thing}', 'dropThing')->middleware('throttle:places');
            Route::post('/rooms', 'add')->middleware('throttle:places');
            Route::get('/rooms/{room}', 'show');
            Route::put('/rooms/{room}', 'update')->middleware('throttle:places');
            Route::post('/rooms/{room}/copy', 'copy')->middleware('throttle:places');
            Route::delete('/rooms/{room}', 'remove')->middleware('throttle:places');
        });
    });
});
