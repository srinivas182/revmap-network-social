<?php

declare(strict_types=1);

namespace App\Modules\Places;

use App\Modules\Places\Contracts\Schools;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use stdClass;

/** Reads the school zone files that a state publishes, and answers which zones hold a home. */
final class SchoolZones implements Schools
{
    /** Each state names its columns in its own way. The first one found is used. */
    private const SCHOOL = ['campus_name', 'school_name', 'school', 'use_desc', 'centre_name', 'name'];

    public function zonedFor(float $lat, float $lng): array
    {
        $point = 'point(?, ?)';
        $found = DB::select("select z.school, z.stage, z.year, s.slug, s.type from place_school_zones z
            left join lateral (select slug, type from place_schools where state = z.state and lower(name) = lower(z.school) limit 1) s on true
            where exists (select 1 from place_school_shapes s where s.zone_id = z.id and not s.is_hole and s.shape @> {$point})
            and not exists (select 1 from place_school_shapes h where h.zone_id = z.id and h.is_hole and h.shape @> {$point})
            order by z.stage, z.school limit 60", [$lng, $lat, $lng, $lat]);
        $schools = [];

        // Victoria has one file for each year of secondary school. A family wants to see the school once.
        foreach ($found as $one) {
            [$stage, $years] = [...explode(', year ', (string) $one->stage, 2), ''];
            $stage = $stage === 'School' && in_array($one->type, ['primary', 'secondary'], true) ? Str::ucfirst((string) $one->type) : $stage;
            $key = Str::lower("{$one->school}|{$stage}");
            $schools[$key] ??= ['school' => (string) $one->school, 'stage' => $stage, 'year' => (int) $one->year, 'slug' => $one->slug, 'years' => []];
            $schools[$key]['years'] = [...$schools[$key]['years'], ...array_map(intval(...), array_filter(explode(' and ', $years)))];
        }

        return array_slice(array_map(fn (array $one): array => ['school' => $one['school'], 'stage' => $one['stage'].self::years($one['years']), 'year' => $one['year'], 'slug' => $one['slug']], array_values($schools)), 0, 12);
    }

    /** @param list<int> $years */
    private static function years(array $years): string
    {
        $years = array_values(array_unique($years));
        sort($years);

        return match (true) {
            $years === [] => '',
            count($years) === 1 => ", year {$years[0]}",
            count($years) > 2 && end($years) - $years[0] === count($years) - 1 => ", years {$years[0]} to ".end($years),
            default => ', years '.implode(', ', array_slice($years, 0, -1)).' and '.end($years),
        };
    }

    public function near(float $lat, float $lng): array
    {
        $found = [];

        // A few for young children and a few for older ones. A combined school counts for both.
        foreach ([['primary', 'combined'], ['secondary', 'combined']] as $types) {
            // About 11 km each way. Further than that is not nearby.
            foreach (DB::table('place_schools')->whereIn('type', $types)->whereBetween('lat', [$lat - 0.1, $lat + 0.1])->whereBetween('lng', [$lng - 0.13, $lng + 0.13])
                ->selectRaw('slug, name, type, sector, sqrt(((lng - ?) * cos(radians(?)) * 111.32) ^ 2 + ((lat - ?) * 110.57) ^ 2) as km', [$lng, $lat, $lat])->orderBy('km')->limit(3)->get() as $one) {
                $found[$one->slug] = ['slug' => (string) $one->slug, 'name' => (string) $one->name, 'type' => (string) $one->type, 'sector' => (string) $one->sector, 'km' => round((float) $one->km, 1)];
            }
        }

        return array_values(collect($found)->sortBy('km')->all());
    }

    public function find(string $slug): ?array
    {
        $one = DB::table('place_schools')->where('id', (int) Str::afterLast($slug, '-'))->first();

        return $one === null ? null : $this->say($one);
    }

    public function typed(string $words, int $most): array
    {
        $words = Str::lower(trim((string) preg_replace('/\s+/', ' ', $words)));

        if (mb_strlen($words) < 4) {
            return [];
        }

        $like = addcslashes($words, '%_\\');

        return array_values(DB::table('place_schools')->whereRaw('lower(name) like ?', ["{$like}%"])->orderBy('name')->orderBy('id')->limit($most)->get()->map(fn (stdClass $one): array => $this->say($one))->all());
    }

    public function reach(string $slug): ?array
    {
        $school = $this->find($slug);

        if ($school === null) {
            return null;
        }

        $shapes = $school['sector'] === 'government' ? DB::table('place_school_shapes')->join('place_school_zones', 'place_school_zones.id', '=', 'zone_id')->where('state', $school['state'])->whereRaw('lower(school) = ?', [Str::lower($school['name'])])->get(['is_hole', 'year', 'shape']) : collect();

        return [
            'year' => $shapes->isEmpty() ? null : (int) $shapes->max('year'), 'zones' => array_values($shapes->where('is_hole', false)->pluck('shape')->all()), 'holes' => array_values($shapes->where('is_hole', true)->pluck('shape')->all()), 'lat' => $school['lat'], 'lng' => $school['lng'],
        ];
    }

    /** @return array{slug: string, name: string, suburb: string, state: string, postcode: string, type: string, sector: string, lat: float, lng: float} */
    private function say(stdClass $one): array
    {
        return ['slug' => (string) $one->slug, 'name' => (string) $one->name, 'suburb' => (string) $one->suburb, 'state' => (string) $one->state, 'postcode' => (string) $one->postcode, 'type' => (string) $one->type, 'sector' => (string) $one->sector, 'lat' => (float) $one->lat, 'lng' => (float) $one->lng];
    }

    /**
     * Replaces a whole state in one go, so visitors never see half a map.
     *
     * @param  array<string, string>  $files  name => GeoJSON
     * @return int how many zones
     */
    public function load(string $state, int $year, array $files): int
    {
        return DB::transaction(function () use ($state, $year, $files): int {
            DB::table('place_school_zones')->where('state', $state)->delete();
            $total = 0;

            foreach ($files as $name => $json) {
                $data = json_decode($json, true);

                if (! is_array($data) || ! is_array($data['features'] ?? null)) {
                    throw new RuntimeException("{$name} is not a GeoJSON file.");
                }

                foreach ($data['features'] as $one) {
                    $total += (int) $this->save($state, $year, $this->stage($name), $one);
                }
            }

            return $total > 0 ? $total : throw new RuntimeException('No school zones were found in this file.');
        });
    }

    /** @param array<string, mixed> $one */
    private function save(string $state, int $year, string $stage, array $one): bool
    {
        $words = array_change_key_case((array) ($one['properties'] ?? []));
        $key = Arr::first(self::SCHOOL, fn (string $name): bool => trim((string) ($words[$name] ?? '')) !== '') ?? throw new RuntimeException('We could not find the school name. Columns: '.implode(', ', array_slice(array_keys($words), 0, 12)));
        $shape = $one['geometry'] ?? null;
        $pieces = match ($shape['type'] ?? null) {
            'Polygon' => [$shape['coordinates']], 'MultiPolygon' => $shape['coordinates'], default => [],
        };

        if ($pieces === []) {
            return false;
        }

        $zone = DB::table('place_school_zones')->insertGetId(['state' => $state, 'school' => mb_substr(trim((string) $words[$key]), 0, 160), 'stage' => $stage, 'year' => $year]);

        foreach ($pieces as $rings) {
            foreach ($rings as $index => $ring) {
                if (abs((float) ($ring[0][0] ?? 0)) > 180) {
                    throw new RuntimeException('This file does not use latitude and longitude. Choose the GeoJSON file.');
                }

                DB::insert('insert into place_school_shapes (zone_id, is_hole, shape) values (?, ?, ?::polygon)', [$zone, $index > 0 ? 'true' : 'false', '('.implode(',', array_map(fn (array $corner): string => '('.(float) $corner[0].','.(float) $corner[1].')', $ring)).')']);
            }
        }

        return true;
    }

    private function stage(string $file): string
    {
        $name = Str::lower($file);
        $years = preg_match_all('/year[ _-]?(\d{1,2})/', $name, $found) > 0 ? ', year '.implode(' and ', array_unique($found[1])) : '';

        return match (true) {
            str_contains($name, 'primary') => 'Primary', str_contains($name, 'junior') => 'Junior secondary', str_contains($name, 'senior') => 'Senior secondary', str_contains($name, 'secondary') => 'Secondary', default => 'School',
        }.$years;
    }
}
