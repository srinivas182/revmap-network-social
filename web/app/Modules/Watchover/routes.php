<?php

declare(strict_types=1);

use App\Modules\Watchover\NoteController;
use Illuminate\Support\Facades\Route;

Route::post('/watch', NoteController::class)->middleware('throttle:form');
