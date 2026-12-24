<?php

declare(strict_types=1);

namespace App\Modules\Adverts;

use App\Models\User;
use App\Modules\Assistant\Contracts\AiDesk;
use App\Modules\Assistant\Contracts\Task;
use App\Modules\Billing\Contracts\Order;
use App\Modules\Billing\Contracts\Till;
use App\Modules\Files\Contracts\BadPicture;
use App\Modules\Files\Contracts\FileStore;
use App\Modules\Files\Contracts\PictureMaker;
use App\Platform\Features\Features;
use App\Platform\Roles\CurrentRole;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** For a local business: buy a spot, see how it does, and keep it. */
final class MyAdvertsController
{
    /** Longer than Stripe keeps its page open. */
    private const HOLD = 35;

    private const RULES = 'You write short adverts for Australian local businesses, shown on a page about a home. Use only the facts given. Never invent a price, discount, award, number, promise, licence or area. No emojis, no capitals for effect, no exclamation marks. '
        .'First line: a headline of at most 8 words, no full stop. Then a blank line. Then one sentence of at most 22 words. Output nothing else.';

    public function __construct(private readonly CurrentRole $current, private readonly Till $till, private readonly FileStore $files) {}

    public function index(#[CurrentUser] User $user, Results $results, Features $features): Response
    {
        $mine = Advert::query()->where('user_id', $user->id)->where(fn ($any) => $any->where('status', '<>', 'unpaid')->orWhere('created_at', '>', now()->subDays(7)))->latest('id')->limit(100)->get();
        $ids = $mine->pluck('id');
        $back = $features->enabled('leads.on', $user) ? $results->of($mine) : null;
        $sums = DB::table('advert_days')->whereIn('advert_id', $ids)->selectRaw('advert_id, sum(views) as views, sum(clicks) as clicks, sum(visits) as visits')->groupBy('advert_id')->get()->keyBy('advert_id');
        $days = DB::table('advert_days')->whereIn('advert_id', $ids)->where('day', '>=', today()->subDays(29)->toDateString())->selectRaw('day, sum(views) as views, sum(clicks) as clicks, sum(visits) as visits')->groupBy('day')->get()->keyBy('day');

        return Inertia::render('adverts/mine', [
            'results' => $back === null ? null : ['total' => $back['total'], 'weeks' => $back['weeks']],
            'open' => $this->till->isOpen($user), 'approved' => $this->current->get()->approved ?? false,
            'adverts' => $mine->map(fn (Advert $one): array => [
                'id' => $one->id, 'business' => $one->business, 'title' => $one->title, 'words' => $one->words, 'spot' => $one->spot->label(), 'postcode' => $one->postcode, 'state' => $one->state(), 'starts' => $one->starts_on->toDateString(), 'ends' => $one->ends_on->toDateString(), 'reason' => $one->reason,
                'daysLeft' => $one->state() === 'live' ? (int) today()->diffInDays($one->ends_on) + 1 : null, 'picture' => $this->picture($one), 'quoteOnly' => $one->quote_only, 'mayEdit' => $this->mayEdit($one), 'edit' => [...$one->only(['title', 'words', 'website', 'phone', 'licence']), ...Arr::except($one->change ?? [], 'picture')], 'needsLicence' => in_array($one->category, Advert::LICENSED, true), 'isChecking' => $one->change !== null, 'hasSite' => $one->website !== null, 'back' => $back['byAdvert'][$one->id] ?? null, 'paid' => $one->paid, 'views' => (int) ($sums->get($one->id)->views ?? 0), 'clicks' => (int) ($sums->get($one->id)->clicks ?? 0), 'visits' => (int) ($sums->get($one->id)->visits ?? 0),
            ]),
            'days' => array_map(fn (int $ago): array => ['at' => $day = today()->subDays($ago)->toDateString(), 'views' => (int) ($days->get($day)->views ?? 0), 'clicks' => (int) ($days->get($day)->clicks ?? 0), 'visits' => (int) ($days->get($day)->visits ?? 0)], range(29, 0)),
            'waits' => DB::table('advert_waits')->where('user_id', $user->id)->orderBy('id')->get()->map(fn (stdClass $one): array => ['id' => $one->id, 'postcode' => $one->postcode, 'spot' => Spot::from((int) $one->spot)->label(), 'told' => $one->told_at !== null]),
        ]);
    }

    public function create(#[CurrentUser] User $user, Request $request, AiDesk $desk): Response
    {
        $again = Advert::query()->where('user_id', $user->id)->whereKey($request->integer('again'))->first();
        $postcode = preg_match('/^\d{4}$/', (string) $request->string('postcode')) === 1 ? (string) $request->string('postcode') : (string) $again?->postcode;

        return Inertia::render('adverts/buy', [
            'postcode' => $postcode, 'spot' => $request->integer('spot') ?: $again?->spot->value, 'ai' => $desk->offer($user, null), 'categories' => Advert::CATEGORIES, 'licensed' => Advert::LICENSED,
            'spots' => $postcode === '' ? [] : $this->spots($postcode, $again), 'open' => $this->till->isOpen($user), 'approved' => $this->current->get()->approved ?? false,
            'again' => $again === null ? null : [...$again->only(['id', 'business', 'category', 'title', 'words', 'website', 'phone', 'licence']), 'picture' => $this->picture($again)],
        ]);
    }

    public function store(#[CurrentUser] User $user, Request $request, PictureMaker $pictures): HttpResponse
    {
        $input = $request->validate([...Advert::rules($request->input('category')), 'starts_on' => ['required', 'date_format:Y-m-d', 'after:today', 'before:'.today()->addYear()->toDateString()], 'months' => ['required', Rule::in([1, 3, 6, 12])], 'again' => ['nullable', 'integer']], Advert::SAY);
        $spot = Spot::from((int) $input['spot']);
        $offer = collect($this->till->shelf('advert'))->firstWhere('rule.spot', $spot->value);
        $file = $request->file('picture');
        $old = Advert::query()->where('user_id', $user->id)->whereKey($input['again'] ?? 0)->first();

        if ($offer === null) {
            throw ValidationException::withMessages(['spot' => 'This spot is not on sale now.']);
        }

        if (! $spot->isStrip() && ! $file instanceof UploadedFile && $old?->picture === null) {
            throw ValidationException::withMessages(['picture' => 'This spot shows a picture. Please add one.']);
        }

        $from = CarbonImmutable::parse($input['starts_on']);
        $to = $from->addDays((int) $offer['rule']['days'] * (int) $input['months'] - 1);
        $advert = DB::transaction(function () use ($user, $input, $spot, $from, $to, $old): Advert {
            Room::lock($input['postcode'], $spot);
            // A second try takes the place of the first, so nobody blocks a spot against themselves.
            Advert::query()->where(['user_id' => $user->id, 'postcode' => $input['postcode'], 'spot' => $spot->value, 'status' => 'unpaid'])->update(['held_until' => null]);

            if (Room::isFull($input['postcode'], $spot, $from, $to)) {
                throw ValidationException::withMessages(['spot' => 'The last place was just taken for these days. Choose another day or spot.']);
            }

            return Advert::query()->create([...Arr::except($input, ['picture', 'again']), 'user_id' => $user->id, 'status' => 'unpaid', 'starts_on' => $from, 'ends_on' => $to, 'held_until' => now()->addMinutes(self::HOLD), 'picture' => $old?->picture]);
        });

        if ($file instanceof UploadedFile) {
            try {
                $advert->update(['picture' => $pictures->make("adverts/{$advert->id}", (string) $file->get(), AdminAdvertsController::PICTURE)]);
            } catch (BadPicture $problem) {
                $advert->delete();

                throw ValidationException::withMessages(['picture' => $problem->getMessage()]);
            }
        }

        return $this->pay($user, $advert, (int) $offer['id']);
    }

    /** They closed the payment page and came back. */
    public function payAgain(#[CurrentUser] User $user, int $id): HttpResponse
    {
        $advert = Advert::query()->where(['user_id' => $user->id, 'status' => 'unpaid'])->findOrFail($id);
        $offer = collect($this->till->shelf('advert'))->firstWhere('rule.spot', $advert->spot->value);
        DB::transaction(function () use ($advert): void {
            Room::lock($advert->postcode, $advert->spot);

            if ($advert->starts_on->lte(today()) || Room::isFull($advert->postcode, $advert->spot, $advert->starts_on, $advert->ends_on, $advert->id)) {
                throw ValidationException::withMessages(['order' => 'These days are gone. Press Use again to choose new ones.']);
            }

            $advert->update(['held_until' => now()->addMinutes(self::HOLD)]);
        });

        return $this->pay($user, $advert, (int) ($offer['id'] ?? 0));
    }

    /** Ask for a quote only, or offer the website too. */
    public function quote(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $only = (bool) $request->validate(['only' => ['required', 'boolean']])['only'];
        Advert::query()->where('user_id', $user->id)->findOrFail($id)->update(['quote_only' => $only]);

        return back()->with('message', $only ? 'People ask you for a quote first.' : 'People can also open your website.');
    }

    /** The old words go on showing until SRE has read the new ones. */
    public function change(#[CurrentUser] User $user, Request $request, PictureMaker $pictures, int $id): RedirectResponse
    {
        $advert = Advert::query()->where('user_id', $user->id)->findOrFail($id);
        abort_unless($this->mayEdit($advert), 409);
        $input = $request->validate(Arr::only(Advert::rules($advert->category), ['title', 'words', 'website', 'phone', 'licence', 'picture']), Advert::SAY);
        $file = $request->file('picture');

        try {
            $picture = $file instanceof UploadedFile ? $pictures->make("adverts/{$advert->id}-".Str::lower(Str::random(6)), (string) $file->get(), AdminAdvertsController::PICTURE) : ($advert->change['picture'] ?? $advert->picture);
        } catch (BadPicture $problem) {
            throw ValidationException::withMessages(['picture' => $problem->getMessage()]);
        }

        $new = ['title' => $input['title'], 'words' => $input['words'] ?? null, 'website' => $input['website'] ?? null, 'phone' => $input['phone'] ?? null, 'licence' => $input['licence'] ?? null, 'picture' => $picture];

        // Nobody has read it yet, so there is nothing to compare.
        if ($advert->status === 'waiting') {
            $advert->update($new);

            return back()->with('message', 'Changed.');
        }

        $advert->update(['change' => $new]);

        return back()->with('message', 'We check it first. Your advert goes on showing as it was.');
    }

    /** Resting costs days: the place stays theirs, and nobody else can have it. */
    public function rest(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $on = (bool) $request->validate(['on' => ['required', 'boolean']])['on'];
        $advert = Advert::query()->where(['user_id' => $user->id, 'status' => 'live'])->findOrFail($id);
        $advert->update(['is_resting' => $on]);

        return back()->with('message', $on ? 'Your advert does not show now. Your place stays yours.' : 'Your advert shows again.');
    }

    public function wait(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $input = $request->validate(['postcode' => ['required', 'digits:4'], 'spot' => ['required', Rule::enum(Spot::class)]]);
        DB::table('advert_waits')->insertOrIgnore(['user_id' => $user->id, 'postcode' => $input['postcode'], 'spot' => (int) $input['spot'], 'created_at' => now()]);

        return back()->with('message', 'You are on the list. We email you when a place is free.');
    }

    public function leave(#[CurrentUser] User $user, int $id): RedirectResponse
    {
        DB::table('advert_waits')->where(['id' => $id, 'user_id' => $user->id])->delete();

        return back()->with('message', 'Removed from the list.');
    }

    /** Drafts or improves the headline and the line. Nothing is saved until they send the advert. */
    public function words(#[CurrentUser] User $user, Request $request, AiDesk $desk): JsonResponse
    {
        $input = $request->validate(['business' => ['required', 'string', 'max:80'], 'category' => ['required', Rule::in(Advert::CATEGORIES)], 'about' => ['nullable', 'string', 'max:500'], 'title' => ['nullable', 'string', 'max:80'], 'words' => ['nullable', 'string', 'max:160'], 'how' => ['nullable', Rule::in(['tidy', 'shorter', 'warmer', 'clearer'])]]);
        $how = ['tidy' => 'Correct spelling and grammar only.', 'shorter' => 'Make it shorter.', 'warmer' => 'Make it warmer.', 'clearer' => 'Use plain words.'][$input['how'] ?? ''] ?? '';
        $facts = implode("\n", array_filter(["Business: {$input['business']}", "Kind: {$input['category']}", filled($input['about'] ?? null) ? "What they say about it: {$input['about']}" : null, $how === '' ? null : "The text to improve:\n".($input['title'] ?? '')."\n\n".($input['words'] ?? '')]));
        $reply = $desk->ask($user, null, $how === '' ? Task::AdvertDraft : Task::AdvertImprove, trim(self::RULES.' '.$how), $facts, 60);
        [$title, $words] = array_pad(preg_split('/\R\s*\R/', trim((string) $reply->text), 2) ?: [], 2, '');

        return response()->json(['title' => $reply->text === null ? null : Str::limit(trim($title, " \t\n\r#*\"."), 80, ''), 'words' => $reply->text === null ? null : Str::limit(trim($words), 160, ''), 'left' => $reply->left, 'problem' => $reply->problem()]);
    }

    private function pay(User $user, Advert $advert, int $product): HttpResponse
    {
        $days = "{$advert->postcode}, {$advert->starts_on->format('j M Y')} to {$advert->ends_on->format('j M Y')}, {$advert->business}";

        try {
            return Inertia::location($this->till->buy($user, $this->current->get(), [new Order($product, $advert->id, $days, postcode: $advert->postcode, times: $advert->months)], '/my-adverts'));
        } catch (ValidationException $problem) {
            $advert->update(['held_until' => null]);

            throw $problem;
        }
    }

    /** @return list<array<string, mixed>> */
    private function spots(string $postcode, ?Advert $again): array
    {
        return array_map(function (array $offer) use ($postcode, $again): array {
            $spot = Spot::from((int) $offer['rule']['spot']);
            $isSame = $again !== null && $again->postcode === $postcode && $again->spot === $spot && in_array($again->state(), ['live', 'planned', 'paused', 'resting'], true);
            $room = Room::first($postcode, $spot, (int) $offer['rule']['days'], $isSame ? $again->ends_on->addDay() : null);

            return ['value' => $spot->value, 'label' => $spot->label(), 'needsPicture' => ! $spot->isStrip(), 'days' => (int) $offer['rule']['days'], 'price' => $this->till->price((int) $offer['id'], postcode: $postcode), 'from' => $room['from']->toDateString(), 'sharing' => $room['sharing'], 'soon' => $room['from']->lte(today()->addDays(7)) || $isSame];
        }, $this->till->shelf('advert'));
    }

    private function mayEdit(Advert $one): bool
    {
        return in_array($one->state(), ['waiting', 'live', 'planned', 'paused', 'resting'], true);
    }

    private function picture(Advert $one): ?string
    {
        return $one->picture === null ? null : $this->files->url($one->picture['place'], "{$one->picture['path']}-s.webp");
    }
}
