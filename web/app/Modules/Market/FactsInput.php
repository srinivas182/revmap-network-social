<?php

declare(strict_types=1);

namespace App\Modules\Market;

use App\Modules\Places\Contracts\PlaceFinder;
use App\Modules\Places\Contracts\Suburb;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** The facts of one home, checked in one place. */
final readonly class FactsInput
{
    public function __construct(private PlaceFinder $places) {}

    /** @return array{facts: array{kind: string, suburb: string, beds: int|null, baths: int|null, cars: int|null, land: int|null}, place: Suburb, leftOut: list<int>, address: string|null} */
    public function read(Request $request): array
    {
        $input = $request->validate(['address' => ['nullable', 'string', 'max:120'], 'kind' => ['required', Rule::in(array_keys(Sale::KINDS))], 'suburb' => ['required', 'string', 'max:100'], 'beds' => ['nullable', 'integer', 'between:0,20'], 'baths' => ['nullable', 'integer', 'between:0,20'], 'cars' => ['nullable', 'integer', 'between:0,20'], 'land' => ['nullable', 'integer', 'between:1,10000000'], 'leftOut' => ['array', 'max:30'], 'leftOut.*' => ['integer']], ['suburb.required' => 'Choose the suburb from the list.']);
        $place = $this->places->named([$input['suburb']])[$input['suburb']] ?? throw ValidationException::withMessages(['suburb' => 'Choose the suburb from the list.']);
        $whole = fn (string $key): ?int => isset($input[$key]) ? (int) $input[$key] : null;

        return ['facts' => ['kind' => $input['kind'], 'suburb' => $place->slug, 'beds' => $whole('beds'), 'baths' => $whole('baths'), 'cars' => $whole('cars'), 'land' => $whole('land')], 'place' => $place, 'leftOut' => array_values(array_map(intval(...), $input['leftOut'] ?? [])), 'address' => $input['address'] ?? null];
    }
}
