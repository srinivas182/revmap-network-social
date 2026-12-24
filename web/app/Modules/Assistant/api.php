<?php

declare(strict_types=1);

namespace App\Modules\Assistant;

use App\Modules\Assistant\Api\AnswerShape;
use Illuminate\Support\Facades\Route;

Route::post('/assistant/ask', [AskController::class, 'ask'])->middleware(['module:access.app', 'module:assistant.ask', 'throttle:ask', 'shape:'.AnswerShape::class]);
