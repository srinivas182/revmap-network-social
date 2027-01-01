<?php

declare(strict_types=1);

namespace App\Modules\Search;

use Illuminate\Support\Facades\Route;

Route::middleware('module:search.site')->group(function (): void {
    Route::controller(SearchController::class)->group(function (): void {
        Route::get('/search', 'index');
        Route::get('/search/compare', 'compare');
        Route::post('/search/words', 'words')->middleware('throttle:form');
        Route::middleware('throttle:map')->group(function (): void {
            Route::get('/search/features', 'features');
            Route::get('/search/features/{id}', 'has')->whereNumber('id');
            Route::get('/search/pins', 'pins');
            Route::get('/search/edges', 'edges');
            Route::get('/search/near', 'near');
        });
    });

    Route::controller(SavedController::class)->group(function (): void {
        Route::get('/searches/{id}/stop', 'stop')->whereNumber('id')->middleware('signed')->name('searches.stop');

        Route::middleware('auth')->group(function (): void {
            Route::get('/saved', 'index');
            Route::get('/saved/folders', 'folders');
            Route::post('/saved/homes/{listing}', 'heart')->whereNumber('listing');
            Route::put('/saved/homes/{id}', 'changeHome')->whereNumber('id');
            Route::delete('/saved/homes/{id}', 'removeHome')->whereNumber('id');
            Route::post('/saved/folders', 'addFolder');
            Route::delete('/saved/folders/{id}', 'removeFolder')->whereNumber('id');
            Route::get('/saved/join/{token}', 'join')->where('token', '[A-Za-z0-9]{32}');
            Route::controller(FolderController::class)->prefix('saved')->group(function (): void {
                Route::post('/invited/{invite}', 'takeUp')->whereNumber('invite')->middleware('throttle:form');
                Route::get('/invite/{token}', 'accept')->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:form');
                Route::get('/files/{id}', 'download')->whereNumber('id');
                Route::put('/files/{id}', 'changeFile')->whereNumber('id');
                Route::delete('/files/{id}', 'removeFile')->whereNumber('id');
                Route::delete('/notes/{id}', 'removeNote')->whereNumber('id');
                Route::prefix('folders/{id}')->whereNumber('id')->group(function (): void {
                    Route::get('/', 'show');
                    Route::put('/', 'update');
                    Route::put('/access', 'access');
                    Route::post('/notes', 'note');
                    Route::post('/files', 'file')->middleware('throttle:form');
                    Route::post('/invites', 'invite')->middleware('throttle:form');
                    Route::delete('/invites/{invite}', 'endInvite')->whereNumber('invite');
                    Route::delete('/people', 'removeEveryone');
                    Route::put('/people/{person}', 'changePerson')->whereNumber('person');
                    Route::delete('/people/{person}', 'removePerson')->whereNumber('person');
                });
            });
            Route::middleware('module:search.alerts')->group(function (): void {
                Route::post('/saved/searches', 'saveSearch');
                Route::put('/saved/searches/{id}', 'changeSearch')->whereNumber('id');
                Route::delete('/saved/searches/{id}', 'removeSearch')->whereNumber('id');
            });
        });
    });
});
