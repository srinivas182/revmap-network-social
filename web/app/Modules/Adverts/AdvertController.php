<?php

declare(strict_types=1);

namespace App\Modules\Adverts;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/** What visitors do with an advert. Only numbers are kept. */
final class AdvertController
{
    public function seen(Request $request): Response
    {
        $ids = $request->validate(['ids' => ['required', 'array', 'max:12'], 'ids.*' => ['integer', 'distinct'], 'clicked' => ['sometimes', 'boolean']]);

        foreach (Advert::query()->whereKey($ids['ids'])->where('status', 'live')->pluck('id') as $id) {
            self::count((int) $id, $request->boolean('clicked') ? 'clicks' : 'views');
        }

        return response()->noContent();
    }

    /** Opens the advertiser's own site. The address comes from our table, so this link cannot be bent to go elsewhere. */
    public function go(int $id): RedirectResponse
    {
        $advert = Advert::query()->where('status', 'live')->whereNotNull('website')->findOrFail($id);
        self::count($advert->id, 'visits');

        return redirect()->away((string) $advert->website);
    }

    private static function count(int $id, string $what): void
    {
        DB::table('advert_days')->upsert([['advert_id' => $id, 'day' => today()->toDateString(), $what => 1]], ['advert_id', 'day'], [$what => DB::raw(match ($what) {
            'views' => 'advert_days.views + 1', 'clicks' => 'advert_days.clicks + 1', default => 'advert_days.visits + 1',
        })]);
    }
}
