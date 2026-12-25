<?php

declare(strict_types=1);

namespace App\Modules\Watchover;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** A browser or the phone app says that something broke. Anyone can send this, so nothing in it is believed. */
final class NoteController
{
    public function __invoke(Request $request, Catcher $catcher): JsonResponse
    {
        $input = $request->validate(['words' => ['required', 'string', 'max:500'], 'page' => ['nullable', 'string', 'max:300'], 'trace' => ['nullable', 'array', 'max:12'], 'trace.*' => ['string', 'max:300']]);
        /** @var list<string> $trace */
        $trace = array_values((array) ($input['trace'] ?? []));
        $catcher->seen($request->is('api/*') ? 'app' : 'browser', (string) $input['words'], $input['page'] ?? null, $trace, (string) ($request->user()?->getAuthIdentifier() ?? $request->ip()));

        return response()->json(['ok' => true]);
    }
}
