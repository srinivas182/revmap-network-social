<?php

declare(strict_types=1);

namespace App\Modules\Records;

use App\Models\User;
use App\Modules\Listings\Contracts\HomeFeatures;
use App\Modules\Listings\Contracts\Kind;
use App\Modules\Listings\Contracts\OwnerHomes;
use App\Modules\Places\Contracts\PostcodeInState;
use App\Modules\Sellers\Contracts\OwnerCards;
use App\Platform\Features\Features;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The Property Card of an owner: their home in photos, room by room. */
final class RecordsController
{
    public function __construct(private readonly Desk $desk, private readonly OwnerCards $cards, private readonly OwnerHomes $homes, private readonly Features $features, private readonly CurrentRole $roles) {}

    public function index(#[CurrentUser] User $user): Response
    {
        $records = Record::query()->with(['rooms', 'photos'])->where('user_id', $user->id)->get()->keyBy('card_id');

        return Inertia::render('records/homes', [
            'homes' => array_map(function (array $card) use ($records): array {
                $record = $records->get($card['id']);

                return ['id' => $card['id'], 'address' => $card['address'], 'done' => $record?->done() ?? 0, 'rooms' => $record?->rooms->count() ?? 0, 'photos' => $record?->photos->where('kind', 'photo')->count() ?? 0, 'front' => $record === null ? null : self::front($record)];
            }, $this->cards->of($user)),
            'kinds' => array_values(array_diff(Kind::Residential->categories(), ['Block of units'])),
        ]);
    }

    public function store(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $input = $request->validate([
            'unit' => ['nullable', 'string', 'max:20', 'regex:/^[\w \-\/.]{1,20}$/'], 'street_number' => ['required', 'string', 'max:30', 'regex:/\d/'], 'street' => ['required', 'string', 'max:120'], 'suburb' => ['required', 'string', 'max:80'], 'state' => ['required', Rule::in(['VIC', 'NSW', 'QLD', 'WA', 'SA', 'TAS', 'ACT', 'NT'])], 'postcode' => ['required', 'digits:4', new PostcodeInState],
            'category' => ['required', Rule::in(Kind::Residential->categories())], 'beds' => ['nullable', 'integer', 'between:0,30'], 'baths' => ['nullable', 'integer', 'between:0,30'], 'cars' => ['nullable', 'integer', 'between:0,30'],
        ], ['street_number.*' => 'Type the number of the house.', 'street.required' => 'Type the street.', 'suburb.required' => 'Choose the suburb.']);
        $same = Arr::first($this->cards->of($user), fn (array $one): bool => $this->plain($one['facts']) === $this->plain($input));

        return redirect('/property-card/'.($same['id'] ?? $this->cards->add($user, [...$input, 'kind' => 'residential'])));
    }

    public function show(#[CurrentUser] User $user, int $card): Response
    {
        [$record, $home] = $this->desk->open($user, $card);
        $counts = $record->photos->where('kind', 'photo')->countBy('room_id');

        return Inertia::render('records/home', [
            'home' => ['id' => $card, 'address' => $home['address'], 'facts' => $home['facts'], 'listing' => $home['listing'], 'front' => self::front($record)],
            'about' => $record->only(Record::ABOUT), 'done' => $record->done(),
            'rooms' => $record->rooms->map(fn (Room $one): array => ['id' => $one->id, 'kind' => $one->kind, 'title' => $one->title(), 'done' => $one->done($record->photos), 'missing' => $one->missing($record->photos), 'area' => $one->area(), 'photos' => (int) ($counts[$one->id] ?? 0), 'photo' => $record->photos->where('kind', 'photo')->firstWhere('room_id', $one->id)?->key, 'things' => $record->things->where('room_id', $one->id)->count()]),
            'totals' => ['photos' => $record->photos->where('kind', 'photo')->count(), 'things' => $record->things->count(), 'receipts' => $record->photos->where('kind', 'receipt')->count(), 'paid' => $record->things->sum(fn (Thing $one): float => (float) $one->paid)],
            'helpers' => $record->helpers()->where('ends_at', '>', now())->get()->map(fn (Helper $one): array => ['id' => $one->id, 'name' => $one->name, 'kind' => $one->kind, 'rooms' => count($one->rooms), 'endsAt' => $one->ends_at->toIso8601String(), 'hasOpened' => $one->seen_at !== null, 'link' => url("/property-card/help/{$one->token}")]),
            'helps' => ['kinds' => Helper::KINDS, 'days' => Helper::DAYS], 'isOld' => $record->isOld(), 'draft' => $this->draft($home['listing']), 'shots' => $home['listing'] === null ? [] : $record->photos->where('kind', 'photo')->map(fn (Photo $one): array => ['id' => $one->id, 'key' => $one->key, 'room' => $record->rooms->find($one->room_id)?->title() ?? 'The home'])->values(),
            'canSell' => $this->features->enabled('module.sellers', $user), 'isSeller' => Arr::first($this->roles->all($user), fn (RoleContext $one): bool => $one->role === Role::Seller) !== null,
            'kinds' => Lists::ROOMS, 'choices' => Lists::CHOICES, 'plans' => Lists::PLANS, 'whens' => OwnerCards::WHEN, 'features' => HomeFeatures::groups(),
        ]);
    }

    public function update(#[CurrentUser] User $user, Request $request, int $card): RedirectResponse
    {
        [$record] = $this->desk->open($user, $card);
        $sum = ['nullable', 'integer', 'between:1,2000000000'];
        $words = fn (int $most): array => ['nullable', 'string', "max:{$most}"];
        $input = $request->validate([
            'plan' => ['sometimes', Rule::in(array_keys(Lists::PLANS))], 'sell_when' => ['sometimes', Rule::in(array_keys(OwnerCards::WHEN))], 'hope' => $sum, 'price_from' => $sum, 'price_to' => $sum,
            'beds' => ['nullable', 'integer', 'between:0,99'], 'baths' => ['nullable', 'integer', 'between:0,99'], 'cars' => ['nullable', 'integer', 'between:0,99'], 'land_m2' => ['nullable', 'integer', 'between:1,100000000'], 'house_m2' => ['nullable', 'integer', 'between:1,1000000'],
            'garden' => $words(200), 'hot_water' => $words(60), 'hot_water_count' => ['nullable', 'integer', 'between:0,20'], 'solar' => $words(100), 'electricity' => $words(300), 'gas' => $words(300), 'features' => ['sometimes', 'array', 'max:130'], 'features.*' => ['string', Rule::in(array_merge(...array_values(HomeFeatures::GROUPS)))],
        ]);

        if (isset($input['price_from'], $input['price_to']) && $input['price_from'] > $input['price_to']) {
            throw ValidationException::withMessages(['price_to' => 'This is lower than the first price.']);
        }

        $record->update(Arr::only($input, Record::ABOUT));
        $this->cards->change($user, $card, Arr::only($input, ['beds', 'baths', 'cars', 'land_m2', 'hope', 'sell_when']));

        return back();
    }

    /** Yes, all of this is still right. Asked again in a year. */
    public function review(#[CurrentUser] User $user, int $card): RedirectResponse
    {
        [$record] = $this->desk->open($user, $card);
        $record->update(['reviewed_at' => now()]);

        return back()->with('message', 'Good. We ask again in a year.');
    }

    public function destroy(#[CurrentUser] User $user, int $card): RedirectResponse
    {
        $this->cards->remove($user, $card);

        return redirect('/property-card')->with('message', 'The card is gone, with its photos.');
    }

    /** The photo that stands for the whole home. */
    public static function front(Record $record): ?string
    {
        $photos = $record->photos->where('kind', 'photo');

        return ($photos->firstWhere('room_id', null) ?? $photos->first())?->key;
    }

    private function draft(?int $listing): bool
    {
        return $listing !== null && (($this->homes->of([$listing])[$listing] ?? null)->isDraft ?? false);
    }

    /** @param array<string, mixed> $facts */
    private function plain(array $facts): string
    {
        return mb_strtolower(preg_replace('/\s+/', ' ', implode('|', array_map(fn (string $key): string => trim((string) ($facts[$key] ?? '')), ['unit', 'street_number', 'street', 'suburb', 'state', 'postcode']))) ?? '');
    }
}
