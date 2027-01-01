<?php

declare(strict_types=1);

namespace App\Modules\Records;

use App\Models\User;
use App\Modules\Listings\Contracts\HomeFeatures;
use App\Modules\Listings\Contracts\Kind;
use App\Modules\Listings\Contracts\OwnerHomes;
use App\Modules\People\Contracts\PublicPeople;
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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The Property Card of an owner: their home in photos, room by room. */
final class RecordsController
{
    public function __construct(private readonly Desk $desk, private readonly OwnerCards $cards, private readonly OwnerHomes $homes, private readonly Features $features, private readonly CurrentRole $roles, private readonly PublicPeople $people) {}

    public function index(#[CurrentUser] User $user): Response
    {
        $records = Record::query()->with(['rooms', 'photos'])->where('user_id', $user->id)->get()->keyBy('card_id');
        $gifts = Gift::query()->where('agent_id', $user->id)->get()->keyBy('record_id');

        return Inertia::render('records/homes', [
            'homes' => array_map(function (array $card) use ($records, $gifts): array {
                $record = $records->get($card['id']);
                $gift = $record === null ? null : $gifts->get($record->id);

                return ['id' => $card['id'], 'address' => $card['address'], 'done' => $record?->done() ?? 0, 'rooms' => $record?->rooms->count() ?? 0, 'photos' => $record?->photos->where('kind', 'photo')->count() ?? 0, 'front' => $record === null ? null : self::front($record), 'for' => $card['isForOther'] ? ($gift->name ?? 'the owner') : null, 'sentAt' => $gift?->sent_at?->toIso8601String()];
            }, $this->cards->of($user)), 'isAgent' => $this->isAgent(), 'waiting' => OwnersController::waiting($user)->with('agent')->limit(10)->get()->map(fn (Gift $one): array => ['id' => $one->id, 'from' => $one->agent->name]),
            'kinds' => [['label' => 'Home', 'items' => array_values(array_diff(Kind::Residential->categories(), ['Block of units']))], ['label' => 'Commercial', 'items' => self::commercial()]],
        ]);
    }

    public function store(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $input = $request->validate([
            'unit' => ['nullable', 'string', 'max:20', 'regex:/^[\w \-\/.]{1,20}$/'], 'street_number' => ['required', 'string', 'max:30', 'regex:/\d/'], 'street' => ['required', 'string', 'max:120'], 'suburb' => ['required', 'string', 'max:80'], 'state' => ['required', Rule::in(['VIC', 'NSW', 'QLD', 'WA', 'SA', 'TAS', 'ACT', 'NT'])], 'postcode' => ['required', 'digits:4', new PostcodeInState],
            'category' => ['required', Rule::in([...Kind::Residential->categories(), ...self::commercial()])], ...OwnersController::rules(), 'beds' => ['nullable', 'integer', 'between:0,30'], 'baths' => ['nullable', 'integer', 'between:0,30'], 'cars' => ['nullable', 'integer', 'between:0,30'],
        ], ['street_number.*' => 'Type the number of the house.', 'street.required' => 'Type the street.', 'suburb.required' => 'Choose the suburb.']);
        $isFor = filled($input['owner_email'] ?? null);
        abort_if($isFor && ! $this->isAgent(), 403);
        $input['kind'] = in_array($input['category'], self::commercial(), true) ? 'commercial' : 'residential';
        $same = Arr::first($this->cards->of($user), fn (array $one): bool => $one['isForOther'] === $isFor && $this->plain($one['facts']) === $this->plain($input));

        $card = $same['id'] ?? DB::transaction(function () use ($user, $input, $isFor): int {
            $card = $this->cards->add($user, $input, $isFor);

            if ($isFor) {
                [$record] = $this->desk->open($user, $card);
                Gift::query()->create(['record_id' => $record->id, 'agent_id' => $user->id, 'name' => $input['owner_name'], 'email' => Str::lower($input['owner_email'])]);
            }

            return $card;
        });

        return redirect("/property-card/{$card}");
    }

    public function show(#[CurrentUser] User $user, int $card): Response
    {
        [$record, $home] = $this->desk->open($user, $card);
        $gift = Gift::query()->where('record_id', $record->id)->first();
        $counts = $record->photos->where('kind', 'photo')->countBy('room_id');

        return Inertia::render('records/home', [
            'home' => ['id' => $card, 'address' => $home['address'], 'facts' => $home['facts'], 'listing' => $home['listing'], 'front' => self::front($record)],
            'about' => $record->only(Record::ABOUT), 'done' => $record->done(),
            'rooms' => $record->rooms->map(fn (Room $one): array => ['id' => $one->id, 'kind' => $one->kind, 'title' => $one->title(), 'done' => $one->done($record->photos), 'missing' => $one->missing($record->photos), 'area' => $one->area(), 'photos' => (int) ($counts[$one->id] ?? 0), 'photo' => $record->photos->where('kind', 'photo')->firstWhere('room_id', $one->id)?->key, 'things' => $record->things->where('room_id', $one->id)->count()]),
            'totals' => ['photos' => $record->photos->where('kind', 'photo')->count(), 'things' => $record->things->count(), 'receipts' => $record->photos->where('kind', 'receipt')->count(), 'paid' => $record->things->sum(fn (Thing $one): float => (float) $one->paid)],
            'helpers' => $record->helpers()->where('ends_at', '>', now())->get()->map(fn (Helper $one): array => ['id' => $one->id, 'name' => $one->name, 'kind' => $one->kind, 'rooms' => count($one->rooms), 'endsAt' => $one->ends_at->toIso8601String(), 'hasOpened' => $one->seen_at !== null, 'link' => url("/property-card/help/{$one->token}")]),
            'helps' => ['kinds' => Helper::KINDS, 'days' => Helper::DAYS], 'isOld' => $record->isOld(), 'draft' => $this->draft($home['listing']), 'shots' => $home['listing'] === null ? [] : $record->photos->where('kind', 'photo')->map(fn (Photo $one): array => ['id' => $one->id, 'key' => $one->key, 'room' => $record->rooms->find($one->room_id)?->title() ?? 'The home'])->values(),
            'gift' => $gift === null ? null : ['name' => $gift->name, 'email' => $gift->email, 'sentAt' => $gift->sent_at?->toIso8601String(), 'until' => $gift->created_at->addDays(Gift::DAYS)->toIso8601String()], 'agent' => OwnersController::of($record, $this->people),
            'canSell' => $gift === null && $this->features->enabled('module.sellers', $user), 'isSeller' => Arr::first($this->roles->all($user), fn (RoleContext $one): bool => $one->role === Role::Seller) !== null,
            'kinds' => Lists::ROOMS, 'choices' => Lists::CHOICES, 'plans' => Lists::PLANS, 'whens' => OwnerCards::WHEN, 'features' => HomeFeatures::groups($home['facts']['kind'] === 'commercial'),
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

    private function isAgent(): bool
    {
        $now = $this->roles->get();

        return $now !== null && $now->wasApproved && in_array($now->role, [Role::Agent, Role::PropertyManager, Role::Agency], true);
    }

    /** @return list<string> without the types that a home has too */
    private static function commercial(): array
    {
        return array_values(array_diff(Kind::Commercial->categories(), ['Other', 'Land / Development', 'Commercial farming']));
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
