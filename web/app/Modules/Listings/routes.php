<?php

declare(strict_types=1);

use App\Modules\Listings\AdminListingsController;
use App\Modules\Listings\ListingsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:agent,agency,staff,property-manager', 'can-do:listings'])->prefix('listings')->controller(ListingsController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::get('/new', 'create')->middleware('approved');
    Route::post('/', 'store')->middleware('approved');

    Route::prefix('{id}')->whereNumber(['id', 'media'])->group(function (): void {
        Route::get('/', 'show');
        Route::get('/edit', 'edit');
        Route::put('/', 'update');
        Route::post('/status', 'move')->middleware('approved');
        Route::post('/draft', 'draft')->middleware('throttle:form');
        Route::post('/improve', 'improve')->middleware('throttle:form');
        Route::post('/photos', 'addPhotos');
        Route::put('/photos', 'arrangePhotos');
        Route::put('/photos/{media}', 'photo');
        Route::delete('/photos/{media}', 'removePhoto');
    });
});

Route::get('/admin/listings', AdminListingsController::class)->middleware(['auth', 'staff:listings']);
