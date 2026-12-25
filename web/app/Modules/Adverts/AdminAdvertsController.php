<?php

declare(strict_types=1);

namespace App\Modules\Adverts;

use App\Modules\Billing\Contracts\Till;
use App\Modules\Files\Contracts\BadPicture;
use App\Modules\Files\Contracts\FileStore;
use App\Modules\Files\Contracts\PictureMaker;
use App\Platform\Audit\Audit;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

/** Admin: every advert, with a pause for one advert, a spot or a postcode. */
final class AdminAdvertsController
{
    public const PICTURE = ['s' => 480, 'm' => 960];

    public function index(Request $request, FileStore $files): Response
    {
        $postcode = (string) $request->string('postcode')->limit(4, '');
        $sums = DB::table('advert_days')->where('day', '>=', today()->subDays(29)->toDateString())->selectRaw('advert_id, sum(views) as views, sum(clicks) as clicks, sum(visits) as visits')->groupBy('advert_id')->get()->keyBy('advert_id');
        $days = DB::table('advert_days')->where('day', '>=', today()->subDays(13)->toDateString())->selectRaw('day, sum(clicks) as clicks, sum(views) as views')->groupBy('day')->get()->keyBy('day');
        $adverts = Advert::query()->where('status', '<>', 'unpaid')->when($postcode !== '', fn ($query) => $query->where('postcode', $postcode))->orderByRaw("(status = 'waiting' or change is not null) desc")->latest('id')->limit(200)->get();

        return Inertia::render('adverts/admin', [
            'postcode' => $postcode, 'categories' => Advert::CATEGORIES, 'licensed' => Advert::LICENSED, 'spots' => array_map(fn (Spot $one): array => ['value' => (string) $one->value, 'label' => $one->label()], Spot::cases()),
            'adverts' => $adverts->map(fn (Advert $one): array => [
                'id' => $one->id, 'campaign' => $one->campaign, 'offer' => $one->offer, 'offerUntil' => $one->offer_until?->toDateString(), 'words' => $one->words, 'website' => $one->website, 'phone' => $one->phone, 'licence' => $one->licence, 'bought' => $one->user_id !== null, 'change' => $one->change === null ? null : [...Arr::except($one->change, 'picture'), 'picture' => $one->change['picture'] === null ? null : $files->url($one->change['picture']['place'], "{$one->change['picture']['path']}-s.webp")], 'reason' => $one->reason, 'business' => $one->business, 'title' => $one->title, 'category' => $one->category, 'spot' => $one->spot->label(), 'postcode' => $one->postcode, 'state' => $one->state(), 'starts' => $one->starts_on->toDateString(), 'ends' => $one->ends_on->toDateString(),
                'picture' => $one->picture === null ? null : $files->url($one->picture['place'], "{$one->picture['path']}-s.webp"), 'views' => (int) ($sums->get($one->id)->views ?? 0), 'clicks' => (int) ($sums->get($one->id)->clicks ?? 0), 'visits' => (int) ($sums->get($one->id)->visits ?? 0),
            ]),
            'pauses' => DB::table('advert_pauses')->whereNull('ended_at')->orderByDesc('id')->get()->map(fn (stdClass $one): array => ['id' => $one->id, 'spot' => $one->spot === null ? null : Spot::from($one->spot)->label(), 'postcode' => $one->postcode, 'reason' => $one->reason, 'at' => CarbonImmutable::parse($one->started_at)->toIso8601String()]),
            'live' => Advert::query()->where('status', 'live')->whereNull('paused_at')->where('starts_on', '<=', today())->where('ends_on', '>=', today())->count(), 'postcodes' => Advert::query()->where('status', 'live')->where('ends_on', '>=', today())->distinct()->count('postcode'),
            'days' => array_map(fn (int $ago): array => ['at' => $day = today()->subDays($ago)->toDateString(), 'views' => (int) ($days->get($day)->views ?? 0), 'clicks' => (int) ($days->get($day)->clicks ?? 0)], range(13, 0)),
        ]);
    }

    public function store(Request $request, PictureMaker $pictures, Audit $audit): RedirectResponse
    {
        $input = $request->validate([...Advert::rules($request->input('category')), 'starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'], 'ends_on' => ['required', 'date_format:Y-m-d', 'after:starts_on']], Advert::SAY);

        $input = Arr::except($input, 'picture');
        $advert = DB::transaction(function () use ($input): Advert {
            $spot = Spot::from((int) $input['spot']);
            Room::lock($input['postcode'], $spot);

            if (Room::isFull($input['postcode'], $spot, CarbonImmutable::parse($input['starts_on']), CarbonImmutable::parse($input['ends_on']))) {
                throw ValidationException::withMessages(['spot' => 'Three advertisers already share this spot on these dates.']);
            }

            return Advert::query()->create([...$input, 'status' => 'live']);
        });

        $file = $request->file('picture');

        if ($file instanceof UploadedFile) {
            try {
                $advert->update(['picture' => $pictures->make("adverts/{$advert->id}", (string) $file->get(), self::PICTURE)]);
            } catch (BadPicture $problem) {
                $advert->delete();

                throw ValidationException::withMessages(['picture' => $problem->getMessage()]);
            }
        }

        $audit->record('advert.added', "advert:{$advert->id}", after: Arr::only($input, ['business', 'postcode', 'spot', 'starts_on', 'ends_on']));

        return back()->with('message', 'The advert is added.');
    }

    /** It starts on its day, or today when that day has passed. The person always gets every day they paid for. */
    public function approve(Audit $audit, Desk $desk, int $id): RedirectResponse
    {
        $adverts = DB::transaction(function () use ($id, $audit): Collection {
            $all = $this->together($id, fn (Builder $query) => $query->where('status', 'waiting'));

            foreach ($all as $advert) {
                $late = $advert->starts_on->lt(today()) ? (int) $advert->starts_on->diffInDays(today()) : 0;
                $advert->update(['status' => 'live', 'starts_on' => $advert->starts_on->addDays($late), 'ends_on' => $advert->ends_on->addDays($late)]);
                $audit->record('advert.approved', "advert:{$advert->id}", after: ['business' => $advert->business, 'starts_on' => $advert->starts_on->toDateString()]);
            }

            return $all;
        });
        $advert = $adverts->firstOrFail();
        $desk->tell($advert, 'Your advert is approved', "{$advert->business} shows in ".($adverts->count() > 4 ? "{$adverts->count()} postcodes" : $adverts->pluck('postcode')->join(', ', ' and ')).", {$advert->spot->label()}, from {$advert->starts_on->format('j F')} to {$advert->ends_on->format('j F')}.", 'See how it does');

        return back()->with('message', $adverts->count() === 1 ? 'Approved. We told them.' : "Approved in {$adverts->count()} postcodes. We told them.");
    }

    /** New words or a new picture for an advert that shows already. */
    public function change(Request $request, Audit $audit, Desk $desk, int $id): RedirectResponse
    {
        $input = $request->validate(['ok' => ['required', 'boolean'], 'reason' => ['nullable', Rule::requiredIf(! $request->boolean('ok')), 'string', 'min:3', 'max:300']], ['reason.required' => 'Say why, so they can fix it.']);
        $isGood = (bool) $input['ok'];
        $advert = DB::transaction(function () use ($id, $isGood, $input, $audit): Advert {
            $all = $this->together($id, fn (Builder $query) => $query->whereNotNull('change'));
            $advert = $all->firstWhere('id', $id) ?? abort(404);
            $before = $advert->only(['title', 'words', 'website', 'phone', 'licence']);
            $new = $isGood ? (array) $advert->change : [];
            $all->each(fn (Advert $one) => $one->update([...$new, 'change' => null]));
            // The months that go on by themselves carry the new words too, without the offer.
            $isGood && Advert::query()->whereIn('renews_of', $all->pluck('id'))->where('status', 'unpaid')->get()->each(fn (Advert $one) => $one->update(Arr::except($new, ['offer', 'offer_until'])));
            $audit->record($isGood ? 'advert.change-approved' : 'advert.change-refused', "advert:{$id}", $before, $advert->only(array_keys($before)), $input['reason'] ?? null);

            return $advert;
        });
        $desk->tell($advert, $isGood ? 'Your new advert shows now' : 'We kept your old advert', $isGood ? "The change to {$advert->business} is approved." : "{$input['reason']} Your advert goes on showing as it was. Change it again when you like.", 'See your adverts');

        return back()->with('message', $isGood ? 'Approved. We told them.' : 'Refused. The old one goes on showing, and we told them why.');
    }

    public function refuse(Request $request, Audit $audit, Desk $desk, Till $till, int $id): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:300']])['reason'];
        $advert = DB::transaction(function () use ($id, $reason, $audit, $till): Advert {
            $all = $this->together($id, fn (Builder $query) => $query->where('status', 'waiting'));
            $advert = $all->firstWhere('id', $id) ?? abort(404);

            foreach ($all as $one) {
                $one->update(['status' => 'refused', 'reason' => $reason]);
                $till->giveBack('advert', $one->id, "Your advert was not approved: {$reason}");
                $audit->record('advert.refused', "advert:{$one->id}", after: ['business' => $one->business], reason: $reason);
            }

            return $advert;
        });
        $desk->tell($advert, 'We could not approve your advert', "{$reason} All your money is on its way back. Change the advert and send it again when you like.", 'Make a new one');

        return back()->with('message', 'Refused. The money goes back, and we told them why.');
    }

    public function pause(Request $request, Audit $audit, int $id): RedirectResponse
    {
        $on = $request->validate(['on' => ['required', 'boolean']])['on'];
        DB::transaction(function () use ($id, $on, $audit): void {
            $advert = Advert::query()->lockForUpdate()->findOrFail($id);

            if ($on && $advert->paused_at === null) {
                $advert->update(['paused_at' => now()]);
            } elseif (! $on && $advert->paused_at !== null) {
                $advert->update(['paused_at' => null, 'ends_on' => $advert->ends_on->addDays(self::days($advert->paused_at, $advert))]);
            }

            $audit->record($on ? 'advert.paused' : 'advert.resumed', "advert:{$id}", after: ['ends_on' => $advert->ends_on->toDateString()]);
        });

        return back()->with('message', $on ? 'Paused. The days are given back when it starts again.' : 'It shows again.');
    }

    public function pauseMany(Request $request, Audit $audit): RedirectResponse
    {
        $input = $request->validate(['spot' => ['nullable', Rule::enum(Spot::class)], 'postcode' => ['nullable', 'digits:4'], 'reason' => ['required', 'string', 'min:3', 'max:300']]);
        DB::table('advert_pauses')->insert(['spot' => $input['spot'] ?? null, 'postcode' => $input['postcode'] ?? null, 'reason' => $input['reason'], 'started_at' => now()]);
        $audit->record('adverts.paused', 'adverts', after: ['spot' => $input['spot'] ?? 'all', 'postcode' => $input['postcode'] ?? 'all'], reason: $input['reason']);

        return back()->with('message', 'Paused.');
    }

    public function resumeMany(Audit $audit, int $id): RedirectResponse
    {
        DB::transaction(function () use ($id, $audit): void {
            $pause = DB::table('advert_pauses')->where('id', $id)->whereNull('ended_at')->lockForUpdate()->first() ?? abort(404);
            DB::table('advert_pauses')->where('id', $id)->update(['ended_at' => now()]);
            $from = CarbonImmutable::parse($pause->started_at);

            Advert::query()->where('status', 'live')->whereNull('paused_at')->where('ends_on', '>=', $from->toDateString())->when($pause->spot !== null, fn ($query) => $query->where('spot', $pause->spot))->when($pause->postcode !== null, fn ($query) => $query->where('postcode', $pause->postcode))
                ->each(function (Advert $advert) use ($from): void {
                    $advert->update(['ends_on' => $advert->ends_on->addDays(self::days($from, $advert))]);
                });
            $audit->record('adverts.resumed', 'adverts', after: ['spot' => $pause->spot ?? 'all', 'postcode' => $pause->postcode ?? 'all']);
        });

        return back()->with('message', 'They show again, and got their days back.');
    }

    /**
     * One answer for the same advert in every postcode it was bought for.
     *
     * @param  Closure(Builder<Advert>): Builder<Advert>  $only
     * @return Collection<int, Advert>
     */
    private function together(int $id, Closure $only): Collection
    {
        $campaign = $only(Advert::query())->whereKey($id)->firstOrFail()->campaign;

        return $only(Advert::query())->where(fn (Builder $any) => $any->whereKey($id)->when($campaign !== null, fn (Builder $query) => $query->orWhere('campaign', $campaign)))->orderBy('id')->lockForUpdate()->get();
    }

    /** Whole days that a paid advert did not show, counted only from its own first day. A started day counts as a day. */
    private static function days(CarbonImmutable $from, Advert $advert): int
    {
        $start = $from->startOfDay()->max($advert->starts_on);

        return $start->gt(today()) ? 0 : (int) $start->diffInDays(today()) + 1;
    }
}
