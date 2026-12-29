<?php

declare(strict_types=1);

namespace App\Modules\Places;

use App\Modules\Places\Contracts\PlaceFinder;
use App\Modules\Places\Contracts\Schools;
use App\Modules\Places\Contracts\Suburb;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use stdClass;

/** Suggestions while someone types a suburb or an address. */
final class PlacesController
{
    public function suburbs(Request $request, PlaceFinder $places, Schools $schools): JsonResponse
    {
        $typed = (string) $request->string('q')->limit(60, '');
        $state = (string) $request->string('state');
        $found = array_map(fn (Suburb $one): array => ['slug' => $one->slug, 'label' => $one->label(), 'name' => $one->name, 'state' => $one->state, 'postcode' => $one->postcode], $places->suburbs($typed, state: preg_match('/^[A-Z]{2,3}$/', $state) === 1 ? $state : null));

        // Only a page that can use a school asks for them.
        if ($request->boolean('schools')) {
            $found = [...array_slice($found, 0, 5), ...array_map(fn (array $one): array => ['slug' => $one['slug'], 'label' => "{$one['name']}, {$one['suburb']} {$one['state']}", 'school' => true], $schools->typed($typed, 5))];
        }

        return response()->json($found)->setPublic()->setMaxAge(3600);
    }

    public function addresses(Request $request): JsonResponse
    {
        $typed = Words::plain((string) $request->string('q')->limit(120, ''));
        $unit = null;

        // 2/12 Sample St and Unit 2, 12 Sample St
        if (preg_match('/^(?:unit |apartment |flat )?([a-z]?\\d+[a-z]?)\\s*[\\/ ]\\s*(\\d+.*)$/', $typed, $part) === 1 && (str_contains($typed, '/') || str_starts_with($typed, 'u') || str_starts_with($typed, 'ap') || str_starts_with($typed, 'fl'))) {
            [, $unit, $typed] = $part;
        }

        if (mb_strlen($typed) < 5 || preg_match('/^\\d/', $typed) !== 1) {
            return response()->json([]);
        }

        $start = fn (string $words): string => addcslashes($words, '%_\\').'%';
        $found = DB::table('place_addresses')->where(fn ($query) => $query->where('typed', 'like', $start($typed))->orWhere('typed', 'like', $start(Words::street($typed))))
            ->when($unit !== null, fn ($query) => $query->where('unit', $unit), fn ($query) => $query->orderByRaw('unit is not null'))->orderBy('typed')->limit(6)->get();

        return response()->json($found->map(fn (stdClass $one): array => ['id' => $one->pid, 'unit' => $one->unit ?? '', 'street_number' => $one->number, 'street' => $one->street, 'suburb' => $one->suburb, 'state' => $one->state, 'postcode' => $one->postcode])->values());
    }
}
