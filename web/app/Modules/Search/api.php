<?php

declare(strict_types=1);

namespace App\Modules\Search;

use App\Modules\Search\Api\CardsShape;
use App\Modules\Search\Api\HomesShape;
use App\Modules\Search\Api\SavedShape;
use App\Modules\Search\Api\WordsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['module:access.app', 'module:search.site'])->group(function (): void {
    Route::get('/homes', [SearchController::class, 'index'])->middleware('shape:'.HomesShape::class);
    Route::post('/homes/words', WordsController::class)->middleware(['module:search.plain-words', 'throttle:form']);
    Route::middleware('throttle:map')->group(function (): void {
        Route::get('/homes/pins', [SearchController::class, 'pins']);
        Route::get('/homes/edges', [SearchController::class, 'edges']);
        Route::get('/homes/near', [SearchController::class, 'near'])->middleware('shape:'.CardsShape::class);
    });

    Route::middleware('auth')->controller(SavedController::class)->group(function (): void {
        Route::get('/saved', 'index')->middleware('shape:'.SavedShape::class);
        Route::post('/homes/{listing}/save', 'heart')->whereNumber('listing');
        Route::put('/saved/homes/{id}', 'changeHome')->whereNumber('id');
        Route::delete('/saved/homes/{id}', 'removeHome')->whereNumber('id');
        Route::post('/saved/folders', 'addFolder');
        Route::delete('/saved/folders/{id}', 'removeFolder')->whereNumber('id');
        Route::middleware('module:search.alerts')->group(function (): void {
            Route::post('/saved/searches', 'saveSearch');
            Route::put('/saved/searches/{id}', 'changeSearch')->whereNumber('id');
            Route::delete('/saved/searches/{id}', 'removeSearch')->whereNumber('id');
        });
    });
});
