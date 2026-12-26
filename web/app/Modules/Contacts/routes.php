<?php

declare(strict_types=1);

namespace App\Modules\Contacts;

use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('contacts')->controller(ContactsController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::post('/', 'store')->middleware('throttle:places');
    Route::get('/file', 'export')->middleware(['recent', 'throttle:form']);
    Route::post('/file/look', 'look')->middleware('throttle:form');
    Route::post('/file', 'import')->middleware('throttle:form');
    Route::post('/known', 'known')->middleware('throttle:form');
    Route::get('/{id}', 'show')->whereNumber('id');
    Route::put('/{id}', 'update')->whereNumber('id');
    Route::delete('/{id}', 'drop')->whereNumber('id');
    Route::put('/{id}/star', 'star')->whereNumber('id');
    Route::post('/{id}/notes', 'note')->whereNumber('id')->middleware('throttle:places');
});
