<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

use App\Modules\Rewards\Api\MyRewardsShape;
use Illuminate\Support\Facades\Route;

Route::get('/rewards', MyRewardsController::class)->middleware(['module:access.app', 'module:rewards.on', 'auth', 'shape:'.MyRewardsShape::class]);
Route::post('/rewards/{id}/again', [MyRewardsController::class, 'again'])->whereNumber('id')->middleware(['module:access.app', 'module:rewards.on', 'auth', 'throttle:form']);
