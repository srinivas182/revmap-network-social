<?php

declare(strict_types=1);

namespace App\Modules\Places;

use App\Modules\Places\Contracts\PlaceFinder;
use App\Modules\Places\Contracts\Suburb;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

final class Places implements PlaceFinder
{
    public function suburbs(string $typed, int $most = 8, ?string $state = null): array
    {
        $typed = Words::plain($typed);

        if (mb_strlen($typed) < 2) {
            return [];
        }

        $query = DB::table('place_suburbs')->when($state !== null, fn ($some) => $some->where('state', $state))->orderByDesc('homes')->orderBy('id')->limit($most);

        if (preg_match('/^\\d{2,4}$/', $typed) === 1) {
            return $this->make($query->whereLike('postcode', $typed.'%'));
        }

        // "richmond vic" and "richmond 3121" find the right Richmond.
        if (preg_match('/^(.+?)\\s+(vic|nsw|qld|wa|sa|tas|act|nt|\\d{4})$/', $typed, $part) === 1) {
            $found = $this->make((clone $query)->whereRaw('lower(name) like ?', [$this->like($part[1])])->where(ctype_digit($part[2]) ? 'postcode' : 'state', Str::upper($part[2])));

            if ($found !== []) {
                return $found;
            }
        }

        return $this->make($query->whereRaw('lower(name) like ?', [$this->like($typed)]));
    }

    public function named(array $slugs): array
    {
        return $slugs === [] ? [] : collect($this->make(DB::table('place_suburbs')->whereIn('slug', $slugs)))->keyBy('slug')->all();
    }

    public function inPostcodes(array $postcodes): array
    {
        return DB::table('place_suburbs')->whereIn('postcode', $postcodes)->orderBy('name')->get(['postcode', 'name'])->groupBy('postcode')->map(fn ($some): array => array_values($some->pluck('name')->all()))->all();
    }

    public function called(array $names): array
    {
        return $names === [] ? [] : $this->make(DB::table('place_suburbs')->whereIn(DB::raw('lower(name)'), array_map(Str::lower(...), $names))->orderByDesc('homes')->limit(100));
    }

    public function near(Suburb $suburb, int $most): array
    {
        // Close enough for a list of neighbours. One degree east is shorter than one degree north.
        return $this->make(DB::table('place_suburbs')->where('slug', '<>', $suburb->slug)->whereBetween('lat', [$suburb->lat - 0.6, $suburb->lat + 0.6])->whereBetween('lng', [$suburb->lng - 0.8, $suburb->lng + 0.8])
            ->orderByRaw('(lat - ?) ^ 2 + ((lng - ?) * 0.8) ^ 2', [$suburb->lat, $suburb->lng])->limit($most));
    }

    public function statesOf(string $postcode): array
    {
        return array_values(DB::table('place_suburbs')->where('postcode', $postcode)->distinct()->orderBy('state')->pluck('state')->map(fn (mixed $one): string => (string) $one)->all());
    }

    public function locate(?string $unit, ?string $number, ?string $street, string $suburb, string $state, string $postcode): ?array
    {
        if ($number !== null && $street !== null) {
            $first = preg_split('/\\s*-\\s*/', Words::plain($number))[0] ?? '';
            $found = DB::table('place_addresses')->where('typed', Words::plain($first).' '.Words::street($street).' '.Words::plain($suburb)." {$postcode}")
                ->orderByRaw('coalesce(unit, ?) = ? desc', ['', $unit === null ? '' : Words::plain($unit)])->orderBy('pid')->first(['lat', 'lng']);

            if ($found !== null) {
                return ['lat' => (float) $found->lat, 'lng' => (float) $found->lng, 'exact' => true];
            }
        }

        $middle = $this->named([$this->slug($suburb, $state, $postcode)])[$this->slug($suburb, $state, $postcode)] ?? null;

        return $middle === null ? null : ['lat' => $middle->lat, 'lng' => $middle->lng, 'exact' => false];
    }

    public function slug(string $suburb, string $state, string $postcode): string
    {
        return Str::slug("{$suburb} {$state} {$postcode}");
    }

    private function like(string $start): string
    {
        return addcslashes($start, '%_\\').'%';
    }

    /** @return list<Suburb> */
    private function make(Builder $query): array
    {
        return array_values($query->get()->map(fn (stdClass $one): Suburb => new Suburb($one->slug, $one->name, $one->state, $one->postcode, (float) $one->lat, (float) $one->lng))->all());
    }
}
