<?php

declare(strict_types=1);

namespace App\Modules\Measure;

use Illuminate\Support\Facades\Route;

Route::post('/choice', ChoiceController::class)->middleware('throttle:form');
