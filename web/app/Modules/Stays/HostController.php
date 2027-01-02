<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Models\User;
use App\Modules\Assistant\Contracts\AiDesk;
use App\Modules\Files\Contracts\BadPicture;
use App\Modules\Files\Contracts\PictureMaker;
use App\Modules\Places\Contracts\PostcodeInState;
use App\Platform\Support\SafeFiles;
use Closure;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** For the owner or manager of a stay: adding it, changing it, and taking it off. */
final class HostController
{
    public const MOST_STAYS = 200;

    public const MOST_PHOTOS = 50;

    public function __construct(private readonly Desk $desk) {}

    public function index(#[CurrentUser] User $user): Response
    {
        $stays = Stay::query()->with('photos')->where('user_id', $user->id)->orderByDesc('updated_at')->get();

        return Inertia::render('stays/host', [
            'firstName' => $user->firstName(),
            'stays' => $stays->map(fn (Stay $one): array => ['id' => $one->id, 'name' => $one->name(), 'place' => $one->suburb === null ? null : "{$one->suburb} {$one->state}", 'slug' => $one->status === 'live' ? $one->slug : null, 'status' => $one->status, 'photo' => $one->photos->first()?->url('s'), 'price' => $one->prices[1] ?? null, 'guests' => $one->guests, 'left' => array_sum(array_map(count(...), $one->status === 'draft' ? $one->missing() : [])), 'reason' => $one->reason, 'newLink' => $one->next_links !== null])->values(),
        ]);
    }

    public function store(#[CurrentUser] User $user): RedirectResponse
    {
        abort_if(Stay::query()->where('user_id', $user->id)->count() >= self::MOST_STAYS, 422, 'This account has '.self::MOST_STAYS.' stays. Ask SRE for more.');
        // One that was started and is still empty is opened again.
        $empty = Stay::query()->where(['user_id' => $user->id, 'status' => 'draft'])->whereNull('title')->whereNull('street')->doesntHave('photos')->first();

        return redirect('/host/stays/'.($empty ?? $this->desk->start($user))->id);
    }

    public function edit(#[CurrentUser] User $user, AiDesk $ai, OwnerStripe $stripe, int $id): Response
    {
        $stay = $this->desk->mine($user, $id);

        return Inertia::render('stays/edit', [
            'stay' => ['id' => $stay->id, 'slug' => $stay->slug, 'name' => $stay->name(), 'status' => $stay->status, 'reason' => $stay->reason, 'address' => $stay->address(), 'nextLinks' => $stay->next_links, 'proof' => array_column($stay->proof, 'name'), 'needsNumber' => $stay->needsNumber(), ...$stay->only(Stay::ABOUT), 'distances' => (object) $stay->distances],
            'photos' => $stay->photos->map->view()->values(), 'missing' => (object) $stay->missing(),
            'lists' => ['kinds' => Lists::KINDS, 'rooms' => Lists::ROOMS, 'features' => Lists::FEATURES, 'near' => Lists::NEAR, 'pays' => Lists::PAYS, 'cancel' => Lists::CANCEL, 'rights' => Lists::RIGHTS],
            'terms' => Terms::now('owner'), 'agreed' => Agreement::query()->where('stay_id', $stay->id)->latest('id')->first()?->created_at->toIso8601String(), 'me' => $user->name, 'ai' => $ai->offer($user, null), 'stripe' => $stripe->state($user->id),
        ]);
    }

    public function update(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $stay = $this->desk->mine($user, $id);
        abort_if($stay->status === 'waiting', 409, 'SRE looks at it now. You can change it after that.');
        $input = $request->validate($this->rules(), [
            'title.required' => 'Give it a name.', 'title.max' => 'Use 60 letters or fewer.', 'street_number.regex' => 'Type the number of the house.', 'about.max' => 'Use 5,000 letters or fewer.', 'site_link.*' => 'Use the whole address, such as https://www.yourhome.com.au', 'pay_link.*' => 'Use the whole address, such as https://buy.stripe.com/your-link',
            'video.*' => 'Use the whole address, starting with https://', 'tour.*' => 'Use the whole address, starting with https://', 'prices.*.min' => 'Use a price of $10 or more.', 'prices.*.integer' => 'Use whole dollars.', 'part.between' => 'Use a number from 5 to 95.', 'now_off.between' => 'Use a number from 1 to 50.', 'cancel_words.required_if' => 'Write your rule.', 'early_from.before' => 'Use a time before your usual one.', 'early_from.required_with' => 'Say from when.', 'late_until.after' => 'Use a time after your usual one.', 'late_until.required_with' => 'Say until when.',
        ]);

        if (isset($input['prices'])) {
            $input['prices'] = array_filter($input['prices'], fn (mixed $one): bool => $one !== null);
            $this->checkPrices($input['prices']);
        }

        if (isset($input['distances'])) {
            $input['distances'] = (object) array_filter(array_map(fn (mixed $one): string => trim((string) $one, ' .'), $input['distances']));
        }

        if ($stay->live_at !== null) {
            $input = $this->keepSafe($stay, $input);
        }

        $stay->update($input);

        return back();
    }

    public function addPhoto(#[CurrentUser] User $user, Request $request, PictureMaker $pictures, int $id): JsonResponse
    {
        $stay = $this->desk->mine($user, $id);
        $input = $request->validate(['key' => ['required', 'uuid'], 'room' => ['required', Rule::in(Lists::ROOMS)], 'photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:20480']], ['photo.mimes' => 'Use a JPG, PNG or WebP photo.', 'photo.max' => 'This photo is over 20 MB.']);
        $known = Photo::query()->where('key', $input['key'])->first();

        if ($known !== null) {
            abort_unless($known->stay_id === $stay->id, 404);

            return response()->json(['photo' => $known->view()]);
        }

        if ($stay->photos->count() >= self::MOST_PHOTOS) {
            throw ValidationException::withMessages(['photo' => 'A stay has '.self::MOST_PHOTOS.' photos at most.']);
        }

        try {
            $made = $pictures->make("stays/{$stay->id}", (string) $request->file('photo')?->get(), Photo::SIZES);
        } catch (BadPicture) {
            throw ValidationException::withMessages(['photo' => 'We cannot read this photo.']);
        }

        return response()->json(['photo' => $stay->photos()->create([...$made, 'key' => $input['key'], 'room' => $input['room'], 'position' => (int) $stay->photos->max('position') + 1])->view()]);
    }

    /** The order of the photos, and the room of each. The first one is the main photo. */
    public function orderPhotos(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $stay = $this->desk->mine($user, $id);
        $input = $request->validate(['photos' => ['required', 'array', 'max:'.self::MOST_PHOTOS], 'photos.*.id' => ['required', 'integer', 'distinct'], 'photos.*.room' => ['required', Rule::in(Lists::ROOMS)]])['photos'];
        DB::transaction(function () use ($stay, $input): void {
            foreach ($input as $at => $one) {
                $stay->photos()->whereKey($one['id'])->update(['position' => $at, 'room' => $one['room']]);
            }
        });

        return back();
    }

    public function dropPhoto(#[CurrentUser] User $user, int $id, int $photo): RedirectResponse
    {
        $this->desk->mine($user, $id)->photos()->findOrFail($photo)->delete();

        return back();
    }

    public function addProof(#[CurrentUser] User $user, Request $request, SafeFiles $files, int $id): RedirectResponse
    {
        $stay = $this->desk->mine($user, $id);
        abort_unless(in_array($stay->status, ['draft', 'more'], true), 409);
        $input = $request->validate(['right' => ['required', Rule::in(array_keys(Lists::RIGHTS))], 'paper' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:15360']], ['paper.mimes' => 'Use a PDF or a photo.', 'paper.max' => 'This file is over 15 MB.', 'right.required' => 'Choose one.']);

        if (count($stay->proof) >= 5) {
            throw ValidationException::withMessages(['paper' => 'Five papers are enough. Take one away first.']);
        }

        $stay->update(['right' => $input['right'], 'proof' => [...$stay->proof, ...$files->store('stay-proofs', [$request->file('paper')])]]);

        return back();
    }

    public function dropProof(#[CurrentUser] User $user, SafeFiles $files, int $id, int $at): RedirectResponse
    {
        $stay = $this->desk->mine($user, $id);
        abort_unless(in_array($stay->status, ['draft', 'more'], true), 409);
        $files->drop([$stay->proof[$at] ?? abort(404)]);
        $stay->update(['proof' => array_values(Arr::except($stay->proof, [$at]))]);

        return back();
    }

    public function send(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $input = $request->validate(['agree' => ['accepted'], 'version' => ['required', 'integer'], 'name' => ['required', 'string', 'min:3', 'max:120', 'regex:/\pL+\s+\pL+/u']], ['agree.accepted' => 'Please read the terms and agree.', 'name.*' => 'Write your first name and surname.']);
        $this->desk->send($user, $this->desk->mine($user, $id), $input['name'], (int) $input['version']);

        return redirect('/host')->with('message', 'Sent. SRE looks at it, and you hear from us.');
    }

    /** Off the site, and back on. Nothing is lost. */
    public function turn(#[CurrentUser] User $user, Request $request, Fees $fees, int $id): RedirectResponse
    {
        $stay = $this->desk->mine($user, $id);
        $isOn = $request->validate(['on' => ['required', 'boolean']])['on'];
        abort_unless($stay->status === ($isOn ? 'off' : 'live'), 409);

        if (! $isOn) {
            $fees->pause($stay);

            return back()->with('message', 'Paused. It costs nothing now, and the paid days wait for you.');
        }

        return $fees->begin($stay) ? back()->with('message', 'Your stay is on the site again.') : redirect('/host/fees')->with(['message' => 'Pay the fee, and it is on the site at once.', 'tone' => 'bad']);
    }

    public function copy(#[CurrentUser] User $user, int $id): RedirectResponse
    {
        $stay = $this->desk->mine($user, $id);
        abort_if(Stay::query()->where('user_id', $user->id)->count() >= self::MOST_STAYS, 422);
        $new = $this->desk->start($user);
        $new->update([...$stay->only(array_diff(Stay::ABOUT, [...Stay::ADDRESS, 'registration', 'private_notes', 'right', 'site_link', 'pay_link'])), 'title' => mb_substr('Copy of '.$stay->name(), 0, 60)]);

        return redirect("/host/stays/{$new->id}")->with('message', 'A copy, without the address, photos and links.');
    }

    public function destroy(#[CurrentUser] User $user, int $id): RedirectResponse
    {
        $this->desk->remove($this->desk->mine($user, $id));

        return redirect('/host')->with('message', 'The stay is gone, with its photos.');
    }

    /** @return array<string, list<mixed>> */
    private function rules(): array
    {
        $count = fn (int $least, int $most): array => ['sometimes', 'nullable', 'integer', "between:{$least},{$most}"];
        $link = ['sometimes', 'nullable', 'string', 'max:500', 'url:https', self::realHost()];

        return [
            'title' => ['sometimes', 'required', 'string', 'min:3', 'max:60'], 'about' => ['sometimes', 'nullable', 'string', 'max:5000'], 'kind' => ['sometimes', 'nullable', Rule::in(Lists::KINDS)], 'is_room' => ['sometimes', 'boolean'],
            'unit' => ['sometimes', 'nullable', 'string', 'max:20', 'regex:/^[\w \-\/.]{1,20}$/'], 'street_number' => ['sometimes', 'nullable', 'string', 'max:30', 'regex:/\d/'], 'street' => ['sometimes', 'nullable', 'string', 'max:120'], 'suburb' => ['sometimes', 'nullable', 'string', 'max:80'], 'state' => ['sometimes', 'nullable', 'required_with:postcode', Rule::in(['VIC', 'NSW', 'QLD', 'WA', 'SA', 'TAS', 'ACT', 'NT'])], 'postcode' => ['sometimes', 'nullable', 'digits:4', new PostcodeInState],
            'guests' => $count(1, 50), 'bedrooms' => $count(0, 30), 'beds' => $count(1, 60), 'baths' => $count(0, 30), 'cars' => $count(0, 30),
            'features' => ['sometimes', 'array', 'max:120'], 'features.*' => ['string', 'distinct', Rule::in(Lists::features())], 'distances' => ['sometimes', 'array:'.implode(',', Lists::NEAR)], 'distances.*' => ['nullable', 'string', 'max:60'],
            'prices' => ['sometimes', 'array:1,2,3,4,5,7'], 'prices.*' => ['nullable', 'integer', 'min:10', 'max:200000'], 'asks_longer' => ['sometimes', 'boolean'], 'cleaning' => $count(0, 5000), 'bond' => $count(0, 50000), 'min_nights' => ['sometimes', 'integer', 'between:1,28'],
            'pays' => ['sometimes', 'nullable', Rule::in(array_keys(Lists::PAYS))], 'pay_at_home' => ['sometimes', 'boolean'], 'part' => ['exclude_unless:pays,part', 'required', 'integer', 'between:5,95'], 'now_off' => ['sometimes', 'nullable', 'integer', 'between:1,50'], 'cancel' => ['sometimes', 'nullable', Rule::in(array_keys(Lists::CANCEL))], 'cancel_words' => ['sometimes', 'nullable', 'required_if:cancel,own', 'string', 'max:1000'],
            'site_link' => $link, 'pay_link' => $link, 'video' => $link, 'tour' => $link, 'arrive' => ['sometimes', 'date_format:H:i'], 'leave' => ['sometimes', 'date_format:H:i'], 'early_from' => ['sometimes', 'nullable', 'required_with:early_price', 'date_format:H:i', 'before:arrive'], 'early_price' => $count(0, 2000), 'late_until' => ['sometimes', 'nullable', 'required_with:late_price', 'date_format:H:i', 'after:leave'], 'late_price' => $count(0, 2000), 'house_rules' => ['sometimes', 'nullable', 'string', 'max:3000'],
            'registration' => ['sometimes', 'nullable', 'string', 'max:60', 'regex:/^[\w \-\/.]+$/'], 'private_notes' => ['sometimes', 'nullable', 'string', 'max:2000'], 'right' => ['sometimes', 'nullable', Rule::in(array_keys(Lists::RIGHTS))],
        ];
    }

    /** A name such as www.yourhome.com.au. A bare number, a name inside a company or a name with a sign-in could hide where it goes. */
    private static function realHost(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $parts = is_string($value) ? parse_url($value) : false;
            $host = is_array($parts) ? (string) ($parts['host'] ?? '') : '';

            if (isset($parts['user']) || isset($parts['port']) || preg_match('/^(?=.{4,190}$)([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$/i', $host) !== 1 || preg_match('/\.(local|internal|localhost|test|example|invalid)$/i', $host) === 1) {
                $fail('Use the whole address of a public website.');
            }
        };
    }

    /** @param array<int|string, int> $prices */
    private function checkPrices(array $prices): void
    {
        $last = 0;
        ksort($prices);

        foreach ($prices as $nights => $price) {
            if ($price < $last) {
                throw ValidationException::withMessages(["prices.{$nights}" => "{$nights} nights cost less than fewer nights. Write the price for all {$nights} nights together."]);
            }

            $last = $price;
        }
    }

    /**
     * SRE checked where the home is, so that stays. A new link waits for a person, and guests keep the old one until then.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function keepSafe(Stay $stay, array $input): array
    {
        $links = Arr::only($input, ['site_link', 'pay_link']);

        if ($links !== []) {
            $next = [...$stay->only(['site_link', 'pay_link']), ...$links];

            if ($next['site_link'] === null && $next['pay_link'] === null) {
                throw ValidationException::withMessages(['site_link' => 'Guests need one link to book.']);
            }

            $input['next_links'] = $next === $stay->only(['site_link', 'pay_link']) ? null : $next;
        }

        return Arr::except($input, [...Stay::ADDRESS, 'registration', 'right', 'site_link', 'pay_link']);
    }
}
