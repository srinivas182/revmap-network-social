<?php

declare(strict_types=1);

namespace App\Modules\Records;

use App\Models\User;
use App\Modules\Listings\Contracts\OwnerHomes;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The owner takes photos, features, sizes and what stays into the draft of their listing. Nothing goes there by itself. */
final readonly class IntoListingController
{
    public function __invoke(#[CurrentUser] User $user, Request $request, Desk $desk, OwnerHomes $homes, int $card): RedirectResponse
    {
        [$record, $home] = $desk->open($user, $card);
        $listing = $home['listing'] === null ? null : ($homes->of([$home['listing']])[$home['listing']] ?? null);
        abort_if($listing === null || ! $listing->isDraft, 409, 'Your home has no draft of a listing now.');
        $input = $request->validate(['photos' => ['present', 'array', 'max:40'], 'photos.*' => ['integer', 'distinct', Rule::in($record->photos->where('kind', 'photo')->where('is_new', false)->pluck('id')->all())], 'features' => ['required', 'boolean'], 'sizes' => ['required', 'boolean'], 'stays' => ['required', 'boolean']]);

        $homes->fill($listing->id, $user, $record->house_m2, $input['features'] ? $record->features : [], self::words($record, (bool) $input['sizes'], (bool) $input['stays']));

        foreach ($record->photos->whereIn('id', $input['photos']) as $photo) {
            $homes->addPhoto($listing->id, $photo->bytes(), $record->rooms->find($photo->room_id)?->title());
        }

        return back()->with('message', 'It is in the draft of your listing now. '.($listing->byOwner ? 'Look at it before you publish.' : 'Your agent sees it.'));
    }

    /** Never a price, a serial number or a note.
     * @return list<string>
     */
    private static function words(Record $record, bool $hasSizes, bool $hasStays): array
    {
        $sizes = $record->rooms->filter(fn (Room $one): bool => $one->area() !== null)->map(fn (Room $one): string => $one->title().' '.($one->long_m !== null && $one->wide_m !== null ? "{$one->long_m} x {$one->wide_m} m" : "{$one->area()} m²"));
        $stays = $record->things->where('stays', true)->where('is_new', false)->map(fn (Thing $one): string => $one->name.($one->brand === null ? '' : " ({$one->brand})"))->unique();

        return array_values(array_filter([$hasSizes && $sizes->isNotEmpty() ? 'Room sizes: '.$sizes->implode(', ').'.' : null, $hasStays && $stays->isNotEmpty() ? 'Stays with the home: '.$stays->implode(', ').'.' : null]));
    }
}
