<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::inertia('/admin/design-guide', 'design-guide/index')->middleware(['auth', 'staff'])->name('design-guide');
