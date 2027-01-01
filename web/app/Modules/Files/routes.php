<?php

declare(strict_types=1);

use App\Modules\Files\MediaController;
use Illuminate\Support\Facades\Route;

// No session or cookies, so a cache may keep the answer for everyone.
Route::get('/media/{place}/{path}', MediaController::class)
    ->where(['place' => '[sr]', 'path' => '(?:(?:listings|people|adverts|banners|stays)/[a-z0-9/_-]+\.(?:webp|pdf)|letters/[a-z0-9/_-]+\.jpg)'])
    ->withoutMiddleware('web');
