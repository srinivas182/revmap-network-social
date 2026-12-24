<?php

declare(strict_types=1);

namespace App\Modules\Adverts;

use App\Modules\Files\Contracts\BadPicture;
use App\Modules\Files\Contracts\FileStore;
use App\Modules\Files\Contracts\PictureMaker;
use App\Platform\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

/** Admin: every advert, with a pause for one advert, a spot or a postcode. */
final class AdminAdvertsController
{
    private const PICTURE = ['s' => 480, 'm' => 960];

    public function index(Request $request, FileStore $files): Response
    {
        $postcode = (string) $request->string('postcode')->limit(4, '');
        $sums = DB::table('advert_days')->where('day', '>=', today()->subDays(29)->toDateString())->selectRaw('advert_id, sum(views) as views, sum(clicks) as clicks, sum(visits) as visits')->groupBy('advert_id')->get()->keyBy('advert_id');
        $days = DB::table('advert_days')->where('day', '>=', today()->subDays(13)->toDateString())->selectRaw('day, sum(clicks) as clicks, sum(views) as views')->groupBy('day')->get()->keyBy('day');
        $adverts = Advert::query()->when($postcode !== '', fn ($query) => $query->where('postcode', $postcode))->orderByRaw("status = 'waiting' desc")->latest('id')->limit(200)->get();

        return Inertia::render('adverts/admin', [
            'postcode' => $postcode, 'categories' => Advert::CATEGORIES, 'licensed' => Advert::LICENSED, 'spots' => array_map(fn (Spot $one): array => ['value' => (string) $one->value, 'label' => $one->label()], Spot::cases()),
            'adverts' => $adverts->map(fn (Advert $one): array => [
                'id' => $one->id, 'business' => $one->business, 'title' => $one->title, 'category' => $one->category, 'spot' => $one->spot->label(), 'postcode' => $one->postcode, 'state' => $one->state(), 'starts' => $one->starts_on->toDateString(), 'ends' => $one->ends_on->toDateString(),
                'picture' => $one->picture === null ? null : $files->url($one->picture['place'], "{$one->picture['path']}-s.webp"), 'views' => (int) ($sums->get($one->id)->views ?? 0), 'clicks' => (int) ($sums->get($one->id)->clicks ?? 0), 'visits' => (int) ($sums->get($one->id)->visits ?? 0),
            ]),
            'pauses' => DB::table('advert_pauses')->whereNull('ended_at')->orderByDesc('id')->get()->map(fn (stdClass $one): array => ['id' => $one->id, 'spot' => $one->spot === null ? null : Spot::from($one->spot)->label(), 'postcode' => $one->postcode, 'reason' => $one->reason, 'at' => CarbonImmutable::parse($one->started_at)->toIso8601String()]),
            'live' => Advert::query()->where('status', 'live')->whereNull('paused_at')->where('starts_on', '<=', today())->where('ends_on', '>=', today())->count(), 'postcodes' => Advert::query()->where('status', 'live')->where('ends_on', '>=', today())->distinct()->count('postcode'),
            'days' => array_map(fn (int $ago): array => ['at' => $day = today()->subDays($ago)->toDateString(), 'views' => (int) ($days->get($day)->views ?? 0), 'clicks' => (int) ($days->get($day)->clicks ?? 0)], range(13, 0)),
        ]);
    }

    public function store(Request $request, PictureMaker $pictures, Audit $audit): RedirectResponse
    {
        $input = $request->validate([
            'spot' => ['required', Rule::enum(Spot::class)], 'postcode' => ['required', 'digits:4'], 'category' => ['required', Rule::in(Advert::CATEGORIES)], 'business' => ['required', 'string', 'max:80'], 'title' => ['required', 'string', 'max:80'], 'words' => ['nullable', 'string', 'max:160'],
            'website' => ['nullable', 'url:https', 'max:300', 'required_without:phone'], 'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+() ]{6,20}$/'], 'licence' => ['nullable', 'string', 'max:40', Rule::requiredIf(in_array($request->input('category'), Advert::LICENSED, true))],
            'starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'], 'ends_on' => ['required', 'date_format:Y-m-d', 'after:starts_on'], 'picture' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ], ['website.required_without' => 'Give a website or a phone number.', 'licence.required' => 'This trade must show its licence number.']);

        $input = Arr::except($input, 'picture');
        $advert = DB::transaction(function () use ($input): Advert {
            DB::select('select pg_advisory_xact_lock(?, ?)', [6_001, (int) $input['postcode'] * 10 + (int) $input['spot']]);
            $same = Advert::query()->where(['postcode' => $input['postcode'], 'spot' => $input['spot'], 'status' => 'live'])->where('starts_on', '<=', $input['ends_on'])->where('ends_on', '>=', $input['starts_on'])->count();

            if ($same >= Spot::SHARED_BY) {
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

    /** Whole days that a paid advert did not show, counted only from its own first day. A started day counts as a day. */
    private static function days(CarbonImmutable $from, Advert $advert): int
    {
        $start = $from->startOfDay()->max($advert->starts_on);

        return $start->gt(today()) ? 0 : (int) $start->diffInDays(today()) + 1;
    }
}
