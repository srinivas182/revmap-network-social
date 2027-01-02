<?php

declare(strict_types=1);

use App\Modules\Files\MediaController;
use App\Modules\Files\StoreController;
use App\Platform\Http\Middleware\EnsureRecentSignIn;
use Illuminate\Support\Facades\Route;

// No session or cookies, so a cache may keep the answer for everyone.
Route::get('/media/{place}/{path}', MediaController::class)
    ->where(['place' => '[sr]', 'path' => '(?:(?:listings|people|adverts|banners|stays)/[a-z0-9/_-]+\.(?:webp|pdf)|letters/[a-z0-9/_-]+\.jpg)'])
    ->withoutMiddleware('web');

Route::middleware(['auth', 'staff:integrations'])->prefix('admin/files')->controller(StoreController::class)->group(function (): void {
    Route::get('/store', 'show')->name('files.store');
    Route::post('/store', 'press')->middleware(['throttle:form', EnsureRecentSignIn::class])->name('files.press');
});
