<?php

declare(strict_types=1);

namespace App\Modules\Search\Api;

use App\Modules\Search\PlainWords;
use App\Platform\Features\Features;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Plain words become filters. The app shows what was understood, and searches with it. */
final class WordsController
{
    public function __invoke(Request $request, PlainWords $reader, Features $features): JsonResponse
    {
        $typed = $request->validate(['words' => ['required', 'string', 'max:300']])['words'];
        $read = $reader->read($typed, $features->enabled('search.ai', $request->user()));

        return response()->json(['filters' => (object) $read['filters']->toArray(), 'left' => $read['left']]);
    }
}
