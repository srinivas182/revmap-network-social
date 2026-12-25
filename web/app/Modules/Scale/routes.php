<?php

declare(strict_types=1);

use App\Modules\Scale\TrialsController;
use Illuminate\Support\Facades\Route;

Route::get('/admin/trials', TrialsController::class)->middleware(['auth', 'staff:health']);
