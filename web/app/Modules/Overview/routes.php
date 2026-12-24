<?php

declare(strict_types=1);

use App\Modules\Overview\OverviewController;
use Illuminate\Support\Facades\Route;

Route::get('/admin', OverviewController::class)->middleware(['auth', 'staff'])->name('overview');
