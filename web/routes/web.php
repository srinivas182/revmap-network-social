<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

// Every module brings its own routes. Only the front door lives here.
Route::inertia('/', 'welcome')->name('home');
