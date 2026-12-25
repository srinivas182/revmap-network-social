<?php

declare(strict_types=1);

namespace App\Modules\Sellers;

use App\Modules\Sellers\Api\FollowShape;
use App\Modules\Sellers\Api\SellShape;
use Illuminate\Support\Facades\Route;

// Papers, agents and payments are on the website. In the app a seller follows the home.
Route::middleware(['module:access.app', 'auth', 'role:seller'])->prefix('sell')->group(function (): void {
    Route::get('/', [SellController::class, 'index'])->middleware('shape:'.SellShape::class);
    Route::get('/homes/{id}', [FollowController::class, 'show'])->whereNumber('id')->middleware('shape:'.FollowShape::class);
    Route::post('/homes/{id}/report', [FollowController::class, 'report'])->whereNumber('id')->middleware('throttle:form');
});
