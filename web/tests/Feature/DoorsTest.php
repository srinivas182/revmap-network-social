<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Routing\Route as Door;
use Illuminate\Support\Facades\Route;

/**
 * Every address that opens without signing in. A new page that is not on this list, and does not ask who you are, fails the test.
 * So a page can only be public because someone wrote it down here.
 */
const OPEN_DOORS = [
    'ANY admin/sign-in',
    'ANY register',
    'GET .well-known/apple-app-site-association',
    'GET .well-known/assetlinks.json',
    'GET /',
    'GET adverts/{id}/go',
    'GET banners/{id}/go',
    'GET agency/{slug}',
    'GET agent/{slug}',
    'GET agents', 'GET agents/compare',
    'GET gift/{token}', 'POST gift/{token}',
    'GET stays', 'GET stays/calendar/{key}.ics', 'GET stays/{slug}', 'GET trips/new', 'GET trips/in', 'POST report/stay/{id}', 'POST stays/words', 'POST stays/{id}/ask', 'GET sitemaps/stays.xml',
    'GET api/v1/ask/{kind}/{id}',
    'GET api/v1/assistant/agents',
    'GET api/v1/assistant/calls/{kind}/{id}',
    'GET api/v1/assistant/who',
    'GET api/v1/call/{token}',
    'GET api/v1/homes',
    'GET api/v1/homes/edges',
    'GET api/v1/homes/near',
    'GET api/v1/homes/pins',
    'GET api/v1/homes/{id}',
    'GET api/v1/homes/{id}/book',
    'GET api/v1/in/{code}',
    'GET api/v1/places',
    'GET api/v1/sign-in/now',
    'GET api/v1/start',
    'GET api/v1/visits/{token}',
    'GET ask/{kind}/{id}',
    'GET assistant/agents',
    'GET assistant/calls/{kind}/{id}',
    'GET assistant/who',
    'GET book/{id}',
    'GET calendar/{token}.ics',
    'GET call/{token}',
    'GET call/{token}/calendar.ics',
    'GET close-account',
    'GET early',
    'GET for/{who}',
    'GET groups',
    'GET groups/places',
    'GET groups/{slug}',
    'GET help',
    'GET help/find',
    'GET help/{slug}',
    'GET in/{code}',
    'GET invite/{token}',
    'GET join',
    'GET llms.txt',
    'GET login',
    'GET sign-in-with/{provider}',
    'GET sign-in-with/{provider}/back',
    'GET media/{place}/{path}',
    'GET moments/picture/{id}',
    'GET passkeys/login/options',
    'GET places/suburbs',
    'GET price-range',
    'GET price-range/how',
    'GET prices',
    'GET property/{slug}',
    'GET r/{code}',
    'GET reference/{token}',
    'GET report/{token}',
    'GET report/{token}/pdf',
    'GET review/{token}', 'GET review/{token}/stop', 'GET reviews/rules', 'GET agents/{id}/reviews',
    'GET calculators', 'GET calculators/duty', 'GET calculators/fees', 'GET calculators/homes',
    'GET meet/{token}', 'GET meet/{token}/join',
    'GET robots.txt',
    'GET s/{token}',
    'GET school/{slug}',
    'GET search',
    // Three pages of the open search: homes side by side, how many homes have a feature, and the features of one home. They only read what the search shows already.
    'GET search/compare',
    'GET search/edges',
    'GET search/features',
    'GET search/features/{id}',
    'GET search/near',
    'GET search/pins',
    'GET news/{id}/stop',
    // Where someone who finds a hole can tell us.
    'GET .well-known/security.txt',
    // The waiting list of a suburb, and yes or no to visitor numbers.
    'GET waiting', 'POST waiting', 'GET waiting/stop/{token}', 'POST waiting/stop/{token}', 'POST choice',
    // An email of a campaign: stop it, press its button, and see that it was opened. The key in the address is 40 letters long.
    'GET campaigns/stop/{token}', 'POST campaigns/stop/{token}', 'GET campaigns/go/{token}', 'GET campaigns/seen/{token}.gif',
    // A friend of a seller or buyer says yes or no.
    'GET campaigns/friend/{token}', 'POST campaigns/friend/{token}',
    'GET searches/{id}/stop',
    'GET sell/join/{token}',
    'GET sell/stop/{id}',
    'GET share-picture.jpg', 'GET shares/invite/{key}/{shape}',
    'GET shares/picture/{id}',
    'GET shares/reel/{token}',
    'GET sitemap.xml',
    'GET sitemaps/homes-{after}.xml',
    'GET sitemaps/pages.xml',
    'GET sitemaps/people.xml',
    'GET suburb/{slug}',
    'GET talk/{id}/{key}',
    'GET talk/{id}/{key}/files/{file}',
    'GET talk/{id}/{key}/news',
    'GET thanks',
    'GET thanks/{token}',
    'GET up',
    'GET visit/{token}',
    'GET visit/{token}/calendar.ics',
    'GET was-this-you/{token}',
    'GET {page}',
    'POST adverts/seen',
    'POST banners/seen',
    'POST api/v1/ask/{kind}/{id}',
    'POST api/v1/assistant/ask',
    'POST api/v1/assistant/calls/{kind}/{id}',
    'POST api/v1/call/{token}/cancel',
    'POST api/v1/homes/words',
    'POST api/v1/homes/{id}/book',
    'POST api/v1/in/{code}',
    'POST api/v1/sign-in',
    'POST api/v1/sign-in/answer',
    'POST api/v1/sign-in/way',
    'POST api/v1/visits/{token}/cancel',
    'POST api/v1/visits/{token}/change',
    'POST api/v1/visits/{token}/feedback',
    'POST api/v1/watch',
    'POST review/{token}',
    'POST ask/{kind}/{id}',
    'POST assistant/answers/{id}',
    'POST assistant/ask', 'POST assistant/hear',
    'POST assistant/calls/{kind}/{id}',
    'POST book/{id}',
    'POST call/{token}/cancel',
    'POST feeds-door',
    'POST feeds/{token}',
    'POST help/ask',
    'POST help/{slug}/vote',
    'POST hooks/email/{key}',
    'POST in/{code}',
    'POST invite/{token}',
    'POST join',
    'POST join/again',
    'POST join/change',
    'POST join/code',
    'POST login',
    'POST login/answer',
    'POST login/restart',
    'POST login/way',
    'POST passkeys/login',
    'POST price-range',
    'POST reference/{token}',
    'POST report/home/{id}',
    'POST search/words',
    'POST soldly/news',
    'POST stripe/news',
    'POST talk/{id}/{key}',
    'POST visit/{token}/cancel',
    'POST visit/{token}/change',
    'POST visit/{token}/feedback', 'POST visit/{token}/news',
    'POST was-this-you/{token}',
    'POST watch',
    // Documents that the agent opened for everyone, and the way to join and get the others. Opening a link gives nothing away.
    'GET papers/home/{home}', 'GET papers/{id}/file', 'GET papers/get/{home}', 'POST papers/join/{home}',
    // A helper of an owner: a link of 40 signs that ends, for the rooms that the owner chose, and only what the helper added.
    'GET property-card/help/{token}', 'GET property-card/help/{token}/photos/{key}', 'POST property-card/help/{token}/photos', 'PUT property-card/help/{token}/photos/{key}', 'POST property-card/help/{token}/sort', 'POST property-card/help/{token}/rooms', 'DELETE property-card/help/{token}/photos/{key}', 'PUT property-card/help/{token}/rooms/{room}', 'POST property-card/help/{token}/things',
    // Soldly sends the card of a seller, signed with the key of both sides. It opens nothing: the seller signs in to take it.
    'POST soldly/cards', 'POST soldly/cards/{arrival}/photos',
    // Counts what a visitor does on the page of a home. It gives nothing back.
    'POST pulse/{home}',
];

/** @return list<string> */
function rules(Door $door): array
{
    return array_map(strval(...), array_filter(Route::gatherRouteMiddleware($door), is_string(...)));
}

function named(Door $door): string
{
    return (count($door->methods()) > 5 ? 'ANY' : $door->methods()[0]).' '.$door->uri();
}

function asks(Door $door): bool
{
    return array_filter(rules($door), fn (string $one): bool => str_starts_with($one, 'Illuminate\\Auth\\Middleware\\Authenticate')) !== [];
}

// The groups of rules are filled in when the site takes its first request.
beforeEach(fn () => app(Kernel::class));

it('opens only the doors on the list without signing in', function (): void {
    $open = collect(Route::getRoutes()->getRoutes())->reject(asks(...))->map(named(...))->unique()->values()->all();

    expect(array_values(array_diff($open, OPEN_DOORS)))->toBe([]);
    // The list never holds a door that is gone.
    expect(array_values(array_diff(OPEN_DOORS, $open)))->toBe([]);
});

it('keeps every HQ page for the SRE team, whoever knocks', function (): void {
    $hq = collect(Route::getRoutes()->getRoutes())->filter(fn (Door $door): bool => str_starts_with($door->uri(), 'admin') && $door->uri() !== 'admin/sign-in');
    expect($hq->count())->toBeGreaterThan(100);
    expect($hq->reject(fn (Door $door): bool => asks($door) && array_filter(rules($door), fn (string $one): bool => str_contains($one, 'EnsureStaff')) !== [])->map(named(...))->values()->all())->toBe([]);

    $pages = $hq->filter(fn (Door $door): bool => in_array('GET', $door->methods(), true))->map(fn (Door $door): string => '/'.preg_replace('/\{[^}]+\}/', '1', $door->uri()))->unique();
    $wrong = [];

    foreach ($pages as $page) {
        // 404 is an address that wants a word where we wrote 1.
        ($answer = $this->get($page))->isRedirect(route('login')) || $answer->isNotFound() || $wrong[] = "guest: {$page}";
    }

    $member = User::factory()->create();

    foreach ($pages as $page) {
        in_array($this->actingAs($member)->get($page)->getStatusCode(), [403, 404], true) || $wrong[] = "member: {$page}";
    }

    expect($wrong)->toBe([]);
});

it('limits how often every page and button can be used', function (): void {
    $free = collect(Route::getRoutes()->getRoutes())->reject(fn (Door $door): bool => array_filter(rules($door), fn (string $one): bool => str_contains($one, 'ThrottleRequests')) !== [])->map(named(...))->values()->all();

    // Photos are many on one page, and the health check is ours.
    expect($free)->toBe(['GET media/{place}/{path}', 'GET up']);
});

it('takes changes only from our own pages', function (): void {
    $machines = collect(Route::getRoutes()->getRoutes())->filter(fn (Door $door): bool => array_diff($door->methods(), ['GET', 'HEAD']) !== [] && ! str_starts_with($door->uri(), 'api/'))
        ->reject(fn (Door $door): bool => array_filter(rules($door), fn (string $one): bool => str_contains($one, 'PreventRequestForgery') || str_contains($one, 'ValidateCsrfToken')) !== [])->map(named(...))->unique()->sort()->values()->all();

    // The first asks who you are and changes nothing. The others prove themselves with their own secret or signature. Stopping a campaign has 40 secret letters in its address, and can only stop emails.
    expect($machines)->toBe(['GET broadcasting/auth', 'POST campaigns/stop/{token}', 'POST feeds-door', 'POST feeds/{token}', 'POST hooks/email/{key}', 'POST soldly/cards', 'POST soldly/cards/{arrival}/photos', 'POST soldly/news', 'POST stripe/news']);
});
