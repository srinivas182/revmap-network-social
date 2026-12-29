<?php

declare(strict_types=1);

use App\Modules\Listings\Contracts\Kind;
use App\Modules\Listings\Listing;
use App\Modules\Listings\ListingInput;
use App\Modules\Places\Contracts\PostcodeInState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

beforeEach(function (): void {
    foreach ([['Melbourne', 'VIC', '3000'], ['Tweed Heads', 'NSW', '4385'], ['Texas', 'QLD', '4385']] as $at => [$name, $state, $postcode]) {
        DB::table('place_suburbs')->insert(['slug' => "s{$at}-".uniqid(), 'name' => $name, 'state' => $state, 'postcode' => $postcode, 'lat' => -37.8, 'lng' => 144.9, 'homes' => 1]);
    }
});

it('refuses a postcode of another state, and trusts what it does not know', function (string $state, string $postcode, bool $fits): void {
    $check = Validator::make(['state' => $state, 'postcode' => $postcode], ['postcode' => [new PostcodeInState]]);
    expect($check->passes())->toBe($fits);
    $fits || expect($check->errors()->first())->toBe("{$postcode} is a postcode in VIC, not in {$state}.");
})->with([['ACT', '3000', false], ['VIC', '3000', true], ['NSW', '4385', true], ['QLD', '4385', true], ['WA', '6999', true]]);

it('wants a price in the box for numbers, and shows plain numbers of a CRM as money', function (): void {
    $words = fn (string $typed): bool => Validator::make(['price_text' => $typed], ListingInput::rules(), ListingInput::WORDS)->passes();
    expect($words('4433'))->toBeFalse()->and($words('$650,000'))->toBeFalse()->and($words('Contact agent'))->toBeTrue()->and($words('$840,000 to $890,000'))->toBeTrue()
        ->and((new Listing(['kind' => Kind::Residential, 'price_text' => '865000']))->priceLabel())->toBe('$865,000');
});
