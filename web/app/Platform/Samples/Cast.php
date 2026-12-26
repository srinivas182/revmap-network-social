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

    /** @var list<array{id: int, agency: int, agent: int, live: bool, rental: bool, number: string, street: string, suburb: string, postcode: string}> */
    public array $homes = [];

    /** @var list<array{id: int, home: int, agency: int, agent: int, starts: string, ends: string}> */
    public array $visits = [];

    /** @var list<int> */
    public array $adverts = [];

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

    /** @return array<string, string> the role to test => the email to sign in with */
    public static function logins(): array
    {
        return array_map(fn (string $key): string => $key.self::DOMAIN, [
            'Buyer' => 'buyer', 'Seller' => 'seller', 'Agent' => 'agent', 'Agency owner' => 'agency', 'Agency staff' => 'staff', 'Buyers agent' => 'buyersagent',
            'Property manager' => 'manager', 'Socialiser' => 'socialiser', 'Community group' => 'community', 'Local advertiser' => 'advertiser',
        ]);
    }
}
