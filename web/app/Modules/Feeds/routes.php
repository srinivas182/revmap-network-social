<?php

declare(strict_types=1);

use App\Modules\Feeds\FeedsController;
use App\Modules\Feeds\ReceiveController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;

// A CRM has no session. Its private address is what proves who it is.
Route::post('/feeds/{token}', ReceiveController::class)->where('token', '[A-Za-z0-9]{48}')->withoutMiddleware(PreventRequestForgery::class);

Route::middleware(['auth', 'staff:feeds'])->prefix('admin/feeds')->controller(FeedsController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::post('/', 'store');
    Route::put('/{id}', 'update')->whereNumber('id');
    Route::post('/upload', 'upload');
    Route::post('/items/{id}/again', 'again')->whereNumber('id');
    Route::get('/files/{id}', 'download')->whereUlid('id');
});
