<?php

declare(strict_types=1);

namespace App\Modules\Measure;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ChoiceController
{
    public function __invoke(Request $request): JsonResponse
    {
        $yes = (bool) $request->validate(['yes' => ['required', 'boolean']])['yes'];

        return response()->json(['ok' => true])->cookie(cookie(Counting::COOKIE, $yes ? 'yes' : 'no', Counting::DAYS * 24 * 60, httpOnly: true, sameSite: 'lax'));
    }
}
