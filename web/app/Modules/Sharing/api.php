<?php

declare(strict_types=1);

namespace App\Modules\Sharing;

use Illuminate\Support\Facades\Route;

// The member's own link, so a home shared from the app counts too.
Route::post('/shares', [ShareController::class, 'store'])->middleware(['module:access.app', 'auth', 'throttle:form']);
