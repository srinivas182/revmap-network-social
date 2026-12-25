<?php

declare(strict_types=1);

namespace App\Modules\Adverts;

use App\Modules\Adverts\Contracts\AdvertSpots;
use App\Modules\Files\Contracts\FileStore;
use App\Platform\Features\Features;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

final class Adverts implements AdvertSpots
{
    public function __construct(private readonly FileStore $files, private readonly Features $features) {}

    public function forPage(string $postcode): array
    {
        $bySpot = $this->live($postcode)->shuffle()->groupBy(fn (Advert $one): int => $one->spot->value);

        return array_map($this->show(...), $this->fill($bySpot->map(fn (Collection $some): array => array_values($some->take(Spot::SHARED_BY)->all()))->all()));
    }

    public function local(string $postcode): array
    {
        return array_values($this->live($postcode)->shuffle()->unique('business')->take(12)->map($this->show(...))->all());
    }

    public function forQuote(int $id): ?array
    {
        $one = Advert::query()->whereKey($id)->whereNotNull('user_id')->first();

        return $one === null || $one->user_id === null || $one->state() !== 'live' ? null : ['title' => $one->title, 'business' => $one->business, 'postcode' => $one->postcode, 'userId' => $one->user_id];
    }

    /** @return Collection<int, Advert> */
    private function live(string $postcode): Collection
    {
        $pauses = DB::table('advert_pauses')->whereNull('ended_at')->where(fn ($any) => $any->whereNull('postcode')->orWhere('postcode', $postcode))->get(['spot']);

        if ($pauses->contains(fn (stdClass $one): bool => $one->spot === null)) {
            return new Collection;
        }

        return Advert::query()->where(['postcode' => $postcode, 'status' => 'live'])->whereNull('paused_at')->where('is_resting', false)->where('starts_on', '<=', today())->where('ends_on', '>=', today())->whereNotIn('spot', $pauses->pluck('spot')->all())->orderBy('id')->get();
    }

    /**
     * Fills as many spots as possible with no kind of business twice. There are at
     * most 3 adverts for each of 4 spots, so trying them all is quick.
     *
     * @param  array<int, list<Advert>>  $bySpot
     * @param  list<string>  $used
     * @return array<int, Advert>
     */
    private function fill(array $bySpot, array $used = []): array
    {
        if ($bySpot === []) {
            return [];
        }

        $spot = array_key_first($bySpot);
        $rest = array_diff_key($bySpot, [$spot => true]);
        $best = $this->fill($rest, $used);

        foreach ($bySpot[$spot] as $advert) {
            if (! in_array($advert->category, $used, true)) {
                $try = [$spot => $advert] + $this->fill($rest, [...$used, $advert->category]);
                // The first of equal answers wins, and the order is already mixed, so all get their turn.
                $best = count($try) > count($best) || (count($try) === count($best) && ! isset($best[$spot])) ? $try : $best;

                if (count($best) === count($bySpot)) {
                    break;
                }
            }
        }

        return $best;
    }

    /** @return array<string, mixed> */
    private function show(Advert $one): array
    {
        return [
            'id' => $one->id, 'business' => $one->business, 'title' => $one->title, 'words' => $one->words, 'category' => $one->category, 'phone' => $one->phone, 'licence' => $one->licence, 'offer' => $one->offer(), 'offerUntil' => $one->offer() === null ? null : $one->offer_until?->toDateString(), 'website' => $one->website !== null && ! $one->quote_only, 'quote' => $one->user_id !== null && $this->features->enabled('leads.on', auth()->user()),
            'picture' => $one->picture === null ? null : $this->files->url($one->picture['place'], "{$one->picture['path']}-m.webp"),
        ];
    }
}
