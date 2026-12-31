<?php

declare(strict_types=1);

namespace App\Modules\Adverts;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/** What visitors do with a banner. Only numbers are kept. */
final class BannerController
{
    public function seen(Request $request): Response
    {
        $ids = $request->validate(['ids' => ['required', 'array', 'max:6'], 'ids.*' => ['integer', 'distinct']])['ids'];
        Banner::showing()->whereKey($ids)->get()->each(fn (Banner $one) => self::count($one->id, 'views'));

        return response()->noContent();
    }

    /** The address comes from our table, so this link cannot be bent to go elsewhere. */
    public function go(int $id): RedirectResponse
    {
        $banner = Banner::showing()->findOrFail($id);
        self::count($banner->id, 'clicks');

        return redirect()->away($banner->link);
    }

    private static function count(int $id, string $what): void
    {
        DB::table('banner_days')->upsert([['banner_id' => $id, 'day' => today()->toDateString(), $what => 1]], ['banner_id', 'day'], [$what => DB::raw($what === 'views' ? 'banner_days.views + 1' : 'banner_days.clicks + 1')]);
    }
}
