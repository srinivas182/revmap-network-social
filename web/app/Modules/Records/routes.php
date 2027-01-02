<?php

declare(strict_types=1);

use App\Modules\Records\HelpersController;
use App\Modules\Records\IntoListingController;
use App\Modules\Records\News;
use App\Modules\Records\OwnersController;
use App\Modules\Records\PaperController;
use App\Modules\Records\PhotosController;
use App\Modules\Records\RecordsController;
use App\Modules\Records\RoomsController;
use App\Modules\Records\SoldlyController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;

// Signed by Soldly with the key that both sides know.
Route::middleware(['module:module.records', 'module:records.soldly', 'throttle:machines'])->withoutMiddleware(PreventRequestForgery::class)->prefix('soldly/cards')->group(function (): void {
    Route::post('/', [SoldlyController::class, 'add']);
    Route::post('/{arrival}/photos', [SoldlyController::class, 'photo'])->whereNumber('arrival');
});

// A helper has no account. The link is long, ends, and opens only the rooms that the owner chose.
Route::middleware(['module:module.records', 'throttle:places'])->prefix('property-card/help/{token}')->where(['token' => '[A-Za-z0-9]{40}'])->controller(HelpersController::class)->group(function (): void {
    Route::get('/', 'show');
    Route::get('/photos/{key}', 'photo')->whereUuid('key');
    Route::post('/photos', 'addPhoto');
    Route::delete('/photos/{key}', 'dropPhoto')->whereUuid('key');
    Route::put('/photos/{key}', 'movePhoto')->whereUuid('key');
    Route::post('/sort', 'sort')->withoutMiddleware('throttle:places')->middleware('throttle:form');
    Route::post('/rooms', 'addRoom');
    Route::put('/rooms/{room}', 'update')->whereNumber('room');
    Route::post('/things', 'addThing');
});

Route::middleware(['auth', 'module:module.records'])->prefix('property-card')->group(function (): void {
    Route::get('/', [RecordsController::class, 'index']);
    Route::post('/', [RecordsController::class, 'store'])->middleware('throttle:form');
    Route::get('/agents', [OwnersController::class, 'find'])->middleware('throttle:places');
    // The link of the email, or the number of a card that waits for the email of who is signed in
    Route::get('/take/{token}', [OwnersController::class, 'show'])->where('token', '[A-Za-z0-9]{40}|\d{1,12}');
    Route::post('/take/{token}', [OwnersController::class, 'take'])->where('token', '[A-Za-z0-9]{40}|\d{1,12}')->middleware('throttle:form');
    Route::get('/soldly/{token}', [SoldlyController::class, 'show'])->where('token', '[A-Za-z0-9]{40}')->middleware('module:records.soldly');
    Route::post('/soldly/{token}', [SoldlyController::class, 'take'])->where('token', '[A-Za-z0-9]{40}')->middleware(['module:records.soldly', 'throttle:form']);
    Route::get('/photos/{key}', [RoomsController::class, 'photo'])->whereUuid('key');
    Route::delete('/photos/{key}', [RoomsController::class, 'dropPhoto'])->whereUuid('key')->middleware('throttle:places');

    Route::prefix('{card}')->whereNumber(['card', 'room', 'thing', 'helper', 'photo'])->group(function (): void {
        Route::get('/', [RecordsController::class, 'show']);
        Route::put('/', [RecordsController::class, 'update'])->middleware('throttle:places');
        Route::delete('/', [RecordsController::class, 'destroy'])->middleware('throttle:form');
        Route::post('/news', News::class)->middleware('throttle:places');
        Route::post('/send', [OwnersController::class, 'send'])->middleware('throttle:form');
        Route::put('/agent', [OwnersController::class, 'choose'])->middleware('throttle:form');
        Route::post('/review', [RecordsController::class, 'review'])->middleware('throttle:form');
        Route::get('/pdf', PaperController::class)->middleware('throttle:form');
        Route::post('/listing', IntoListingController::class)->middleware('throttle:form');
        Route::post('/helpers', [HelpersController::class, 'add'])->middleware('throttle:form');
        Route::delete('/helpers/{helper}', [HelpersController::class, 'end'])->middleware('throttle:form');
        Route::controller(PhotosController::class)->group(function (): void {
            Route::get('/photos', 'index');
            Route::post('/sort', 'sort')->middleware('throttle:form');
            Route::put('/photos/{photo}', 'move')->middleware('throttle:places');
            Route::put('/rooms', 'orderRooms')->middleware('throttle:places');
        });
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
