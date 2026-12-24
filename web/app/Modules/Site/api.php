<?php

declare(strict_types=1);

namespace App\Modules\Site;

use App\Modules\Site\Api\HomeController;
use App\Modules\Site\Api\HomeShape;
use Illuminate\Support\Facades\Route;

Route::get('/homes/{id}', HomeController::class)->whereNumber('id')->middleware(['module:access.app', 'module:site.public', 'shape:'.HomeShape::class]);
