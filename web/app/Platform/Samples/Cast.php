<?php

declare(strict_types=1);

namespace App\Platform\Samples;

use App\Models\User;

/** The made-up people, agencies and homes that the modules share while they make samples. */
final class Cast
{
    /** Nothing under .test ever exists, so no email can reach anyone. */
    public const DOMAIN = '@sample.test';

    /** @var array<string, User> */
    private array $people = [];

    /** @var array<string, int> */
    public array $agencies = [];

    /** @var list<array{id: int, agency: int, agent: int, live: bool, rental: bool, number: string, street: string, suburb: string, postcode: string, price: int|null}> */
    public array $homes = [];

    /** @var list<array{id: int, home: int, agency: int, agent: int, starts: string, ends: string}> */
    public array $visits = [];

    /** @var list<int> */
    public array $adverts = [];

    /** Who said yes to the words, for the settings that ask for a name. */
    public const APPROVED = 'Test site only, words agreed 26 December 2026';

    public function add(string $key, string $name): User
    {
        $user = new User(['name' => $name, 'email' => $key.self::DOMAIN]);
        $user->forceFill(['email_verified_at' => now()])->save();

        return $this->people[$key] = $user;
    }

    public function person(string $key): User
    {
        return $this->people[$key];
    }

    /** @return array{id: int, agency: int, agent: int, live: bool, rental: bool, number: string, street: string, suburb: string, postcode: string, price: int|null} a home for sale, or to rent, of one agent */
    public function home(string $agent, int $at = 0, bool $rental = false): array
    {
        $id = $this->person($agent)->id;

        return array_values(array_filter($this->homes, fn (array $home): bool => $home['live'] && $home['agent'] === $id && $home['rental'] === $rental))[$at];
    }

    /** @return array<string, string> the role to test => the email to sign in with */
    public static function logins(): array
    {
        return array_map(fn (string $key): string => $key.self::DOMAIN, [
            'Buyer' => 'buyer', 'Seller' => 'seller', 'Agent' => 'agent', 'Agency owner' => 'agency', 'Agency staff' => 'staff', 'Buyers agent' => 'buyersagent',
            'Property manager' => 'manager', 'Socialiser' => 'socialiser', 'Community group' => 'community', 'Local advertiser' => 'advertiser', 'Stay owner' => 'host', 'Guest' => 'guest',
        ]);
    }
}
