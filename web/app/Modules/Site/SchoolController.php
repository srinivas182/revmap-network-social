<?php

declare(strict_types=1);

namespace App\Modules\Site;

use App\Modules\Places\Contracts\Schools;
use App\Modules\Search\Contracts\HomeLists;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** One page for each school: the homes in its zone, or close to it when no zone is published. */
final class SchoolController
{
    public function __invoke(Request $request, Schools $schools, HomeLists $lists, string $slug): Response|RedirectResponse
    {
        $school = $schools->find($slug) ?? abort(404);

        if ($slug !== $school['slug']) {
            return redirect()->to("/school/{$school['slug']}", 301);
        }

        $reach = $schools->reach($slug);
        $zoned = ($reach['zones'] ?? []) !== [];
        ['total' => $sales, 'homes' => $homes] = $lists->nearSchool($slug, 'buy', 8);
        ['total' => $lets, 'homes' => $rentals] = $lists->nearSchool($slug, 'rent', 4);
        $user = $request->user();
        $where = $zoned ? "in the zone of {$school['name']}" : 'within '.(int) Schools::NEAR_KM." km of {$school['name']}";

        return Inertia::render('site/school', [
            'school' => $school, 'zoned' => $zoned, 'year' => $reach['year'] ?? null, 'km' => (int) Schools::NEAR_KM, 'homes' => $homes, 'rentals' => $rentals, 'sales' => $sales, 'lets' => $lets,
            'near' => array_values(array_filter($schools->near($school['lat'], $school['lng']), fn (array $one): bool => $one['slug'] !== $slug)),
            'saved' => $user === null ? [] : $lists->savedBy((int) $user->getAuthIdentifier(), array_column([...$homes, ...$rentals], 'id')),
        ])->withViewData(Seo::view("Homes near {$school['name']}, {$school['suburb']}", "{$sales} for sale and {$lets} for rent {$where}.", "/school/{$slug}", $homes[0]['photos'][0] ?? null, [
            ['@type' => 'School', 'name' => $school['name'], 'url' => url("/school/{$slug}"), 'address' => ['@type' => 'PostalAddress', 'addressLocality' => $school['suburb'], 'addressRegion' => $school['state'], 'postalCode' => $school['postcode'], 'addressCountry' => 'AU'], 'geo' => ['@type' => 'GeoCoordinates', 'latitude' => $school['lat'], 'longitude' => $school['lng']]],
            Seo::crumbs([['Home', '/'], [$school['name'], "/school/{$slug}"]]),
        ], $sales + $lets > 0));
    }
}
