<?php

declare(strict_types=1);

namespace App\Modules\Places\Contracts;

/** Suburbs and addresses of Australia, kept in our own database. No outside service sees what people look for. */
interface PlaceFinder
{
    /** @return list<Suburb> as someone types a name or postcode, of one state when it is given */
    public function suburbs(string $typed, int $most = 8, ?string $state = null): array;

    /**
     * @param  list<string>  $slugs
     * @return array<string, Suburb>
     */
    public function named(array $slugs): array;

    /**
     * @param  list<string>  $names
     * @return list<Suburb> every suburb with exactly one of these names, the biggest first
     */
    public function called(array $names): array;

    /** @return list<Suburb> the suburbs closest to this one */
    public function near(Suburb $suburb, int $most): array;

    /** @return array{lat: float, lng: float, exact: bool}|null exact is false when only the suburb is known */
    public function locate(?string $unit, ?string $number, ?string $street, string $suburb, string $state, string $postcode): ?array;

    /**
     * @param  list<string>  $postcodes
     * @return array<string, list<string>> postcode => its suburbs by name
     */
    public function inPostcodes(array $postcodes): array;

    /** @return list<string> the states where this postcode is, or none when we do not know it */
    public function statesOf(string $postcode): array;

    public function slug(string $suburb, string $state, string $postcode): string;
}
