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
        $found = DB::select("select z.school, z.stage, z.year from place_school_zones z
            where exists (select 1 from place_school_shapes s where s.zone_id = z.id and not s.is_hole and s.shape @> {$point})
            and not exists (select 1 from place_school_shapes h where h.zone_id = z.id and h.is_hole and h.shape @> {$point})
            order by z.stage, z.school limit 12", [$lng, $lat, $lng, $lat]);

        return array_values(array_map(fn (stdClass $one): array => ['school' => (string) $one->school, 'stage' => (string) $one->stage, 'year' => (int) $one->year], $found));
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
