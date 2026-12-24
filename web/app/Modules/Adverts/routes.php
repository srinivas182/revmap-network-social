<?php

declare(strict_types=1);

namespace App\Modules\Adverts;

use Illuminate\Support\Facades\Route;

Route::post('/adverts/seen', [AdvertController::class, 'seen'])->middleware('throttle:form');
Route::get('/adverts/{id}/go', [AdvertController::class, 'go'])->whereNumber('id')->middleware('throttle:form');

Route::middleware(['auth', 'staff:adverts'])->prefix('admin/adverts')->controller(AdminAdvertsController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::post('/', 'store');
    Route::put('/{id}/pause', 'pause')->whereNumber('id');
    Route::post('/pauses', 'pauseMany');
    Route::delete('/pauses/{id}', 'resumeMany')->whereNumber('id');
});
