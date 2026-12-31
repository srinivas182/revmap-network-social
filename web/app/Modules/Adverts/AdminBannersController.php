<?php

declare(strict_types=1);

namespace App\Modules\Adverts;

use App\Modules\Files\Contracts\BadPicture;
use App\Modules\Files\Contracts\FileStore;
use App\Modules\Files\Contracts\PictureMaker;
use App\Platform\Audit\Audit;
use App\Platform\Support\PublicWebsite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Admin: banners that SRE puts on the site itself, with places, days, an order and numbers. */
final class AdminBannersController
{
    private const SIZES = ['s' => 640, 'm' => 1600];

    public function __construct(private readonly Audit $audit, private readonly PictureMaker $pictures, private readonly FileStore $files) {}

    public function index(): Response
    {
        $sums = DB::table('banner_days')->where('day', '>=', today()->subDays(29)->toDateString())->selectRaw('banner_id, sum(views) as views, sum(clicks) as clicks')->groupBy('banner_id')->get()->keyBy('banner_id');
        $all = Banner::query()->orderBy('position')->orderBy('id')->limit(200)->get();

        return Inertia::render('adverts/banners', [
            'today' => today()->toDateString(), 'places' => array_map(fn (BannerPlace $one): array => ['value' => $one->value, 'label' => $one->label(), 'size' => $one->size()], BannerPlace::cases()),
            'banners' => $all->map(fn (Banner $one): array => [
                'id' => $one->id, 'business' => $one->business, 'title' => $one->title, 'link' => $one->link, 'places' => $one->places, 'starts' => $one->starts_on?->toDateString(), 'ends' => $one->ends_on?->toDateString(), 'on' => $one->is_on, 'state' => $one->state(),
                'picture' => $one->picture === null ? null : $this->files->url($one->picture['place'], "{$one->picture['path']}-s.webp"), 'views' => (int) ($sums->get($one->id)->views ?? 0), 'clicks' => (int) ($sums->get($one->id)->clicks ?? 0),
            ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $input = $this->input($request, true);
        $banner = DB::transaction(function () use ($input, $request): Banner {
            $banner = Banner::query()->create([...$input, 'position' => (int) Banner::query()->max('position') + 1]);
            $this->picture($banner, $request);

            return $banner;
        });
        $this->audit->record('banner.added', "banner:{$banner->id}", after: Arr::only($input, ['business', 'link', 'places', 'starts_on', 'ends_on']));

        return back()->with('message', $banner->state() === 'live' ? 'The banner is on the site.' : 'The banner is saved.');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $banner = Banner::query()->findOrFail($id);
        $before = $banner->only(['business', 'title', 'link', 'places', 'is_on']);
        $input = $this->input($request, false);
        DB::transaction(function () use ($banner, $input, $request): void {
            $banner->update($input);
            $this->picture($banner, $request);
        });
        $this->audit->record('banner.changed', "banner:{$id}", $before, $banner->only(array_keys($before)));

        return back()->with('message', 'Saved.');
    }

    public function switch(Request $request, int $id): RedirectResponse
    {
        $on = (bool) $request->validate(['on' => ['required', 'boolean']])['on'];
        $banner = Banner::query()->findOrFail($id);
        $banner->update(['is_on' => $on]);
        $this->audit->record($on ? 'banner.on' : 'banner.off', "banner:{$id}");

        return back()->with('message', $on ? 'Switched on.' : 'Switched off. Nobody sees it now.');
    }

    /** One step up or down. The first one shows first. */
    public function move(Request $request, int $id): RedirectResponse
    {
        $up = (bool) $request->validate(['up' => ['required', 'boolean']])['up'];
        DB::transaction(function () use ($id, $up): void {
            $ids = Banner::query()->orderBy('position')->orderBy('id')->lockForUpdate()->pluck('id')->all();
            $at = array_search($id, $ids, true);
            abort_unless(is_int($at), 404);
            $to = $up ? $at - 1 : $at + 1;

            if (isset($ids[$to])) {
                [$ids[$at], $ids[$to]] = [$ids[$to], $ids[$at]];
            }

            foreach ($ids as $position => $one) {
                Banner::query()->whereKey($one)->update(['position' => $position + 1]);
            }
        });

        return back();
    }

    public function destroy(int $id): RedirectResponse
    {
        $banner = Banner::query()->findOrFail($id);
        $banner->delete();
        $banner->picture === null || $this->forget($banner->picture);
        $this->audit->record('banner.deleted', "banner:{$id}", $banner->only(['business', 'title', 'link']));

        return back()->with('message', 'Deleted.');
    }

    /** @return array<string, mixed> */
    private function input(Request $request, bool $isNew): array
    {
        $input = $request->validate([
            'business' => ['required', 'string', 'max:80'], 'title' => ['required', 'string', 'max:120'], 'link' => ['required', 'url:http,https', 'max:300', new PublicWebsite], 'places' => ['required', 'array', 'min:1'], 'places.*' => ['distinct', Rule::enum(BannerPlace::class)],
            'starts_on' => ['nullable', 'date_format:Y-m-d'], 'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.($request->filled('starts_on') ? 'starts_on' : 'today')], 'is_on' => ['required', 'boolean'],
            'picture' => [$isNew ? 'required' : 'nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:10240', Rule::dimensions()->minWidth(480)],
        ], [
            'link.url' => 'The link must start with https:// or http://', 'places.required' => 'Choose at least one place.', 'ends_on.after_or_equal' => 'The last day is before the first one, or it is over already.', 'picture.required' => 'Choose a picture.', 'picture.mimes' => 'Choose a JPG, PNG or WebP picture.', 'picture.dimensions' => 'This picture is too small. It must be 480 wide or more.',
        ]);

        return [...Arr::except($input, 'picture'), 'places' => array_values($input['places']), 'starts_on' => $input['starts_on'] ?? null, 'ends_on' => $input['ends_on'] ?? null];
    }

    private function picture(Banner $banner, Request $request): void
    {
        $file = $request->file('picture');

        if (! $file instanceof UploadedFile) {
            return;
        }

        $old = $banner->picture;

        try {
            $banner->update(['picture' => $this->pictures->make("banners/{$banner->id}", (string) $file->get(), self::SIZES)]);
        } catch (BadPicture $problem) {
            throw ValidationException::withMessages(['picture' => $problem->getMessage()]);
        }

        $old === null || $this->forget($old);
    }

    /** @param array{place: string, path: string, width: int, height: int} $picture */
    private function forget(array $picture): void
    {
        foreach (array_keys(self::SIZES) as $size) {
            $this->files->delete($picture['place'], "{$picture['path']}-{$size}.webp");
        }
    }
}
