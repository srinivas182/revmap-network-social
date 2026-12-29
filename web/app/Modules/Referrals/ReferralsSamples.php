<?php

declare(strict_types=1);

namespace App\Modules\Referrals;

use App\Models\User;
use App\Platform\Roles\Role;
use App\Platform\Samples\AddsSamples;
use App\Platform\Samples\Cast;
use App\Platform\Samples\ProvidesSamples;
use Illuminate\Support\Facades\DB;

/** A few people who were referred, one in each step, so every page has something to try. */
final readonly class ReferralsSamples implements AddsSamples, ProvidesSamples
{
    private const PEOPLE = [['seller', 'Grace Ward', 'Torquay', '3228', 'new'], ['investor', 'Harry Moss', 'Geelong', '3220', 'new'], ['seller', 'Lily Shaw', 'Lara', '3212', 'offered'], ['buyer', 'Oscar Bell', 'Leopold', '3224', 'working'], ['tenant', 'Ivy Cole', 'Ocean Grove', '3226', 'working'], ['seller', 'Max Ford', 'Geelong', '3220', 'lost']];

    private const SAID = [
        'buyer' => ['value' => 850000, 'when' => 'three', 'beds' => 3, 'loan' => 'yes'], 'tenant' => ['value' => 620, 'when' => 'now', 'people' => 2, 'pets' => 'One small dog'],
        'seller' => ['type' => 'residential', 'value' => 900000, 'when' => 'three', 'tenure' => 'owner'], 'investor' => ['type' => 'residential', 'value' => 650, 'when' => 'now', 'tenure' => 'empty'],
    ];

    public function __construct(private Desk $desk) {}

    public function order(): int
    {
        return 90;
    }

    public function samples(Cast $cast): void
    {
        $this->add();
    }

    public function add(): void
    {
        $from = User::query()->where('email', 'socialiser'.Cast::DOMAIN)->first();
        $agent = User::query()->where('email', 'agent'.Cast::DOMAIN)->first();
        $staff = User::query()->where('is_staff', true)->orderBy('id')->first();

        if ($from === null || $agent === null || DB::table('referrals')->exists()) {
            return;
        }

        foreach (self::PEOPLE as $at => [$kind, $name, $suburb, $postcode, $step]) {
            $what = Kind::from($kind);
            $one = $this->desk->send($from, Role::Socialiser, $what, ['name' => $name, 'phone' => '0400 557 '.(100 + $at), 'email' => 'referred'.$at.Cast::DOMAIN, 'suburb' => $suburb, 'state' => 'VIC', 'postcode' => $postcode, 'street' => $what->goesToSre() ? (10 + $at).' Sample Street' : null, 'words' => 'We worked together for years. Please call after five.', 'details' => self::SAID[$kind], 'agreement' => Desk::agreement($what->goesToSre() ? 'Social Real Estate' : $agent->name)], $what->goesToSre() ? null : $agent->id);
            $step === 'working' && $this->desk->answer($one, $agent, true);
            $step === 'offered' && $this->desk->offer($one, $agent->id, $staff ?? $agent);
            $step === 'lost' && $this->desk->end($one, false, 'They keep the home for now', $staff);
        }
    }
}
