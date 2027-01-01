<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

use App\Models\User;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Modules\Sharing\Contracts\ShareTrail;
use App\Platform\Settings\Settings;

/** Looks for signs that a reward is not real. A sign never takes a reward away: a person at SRE looks at it. */
final class Checks
{
    public const SIGNS = [
        'own' => ['Their own visit or purchase', 'The person who earns is also the one who paid, asked or bought.'],
        'device' => ['Same browser', 'The person who earns used the same browser as the one who paid, asked or bought.'],
        'phone' => ['Same phone number', 'The person who earns has the same phone number as the one who paid, asked or bought.'],
        'agency' => ['Works at the customer', 'The person who earns works at the agency that paid.'],
        'repeated' => ['One browser, many people', 'Many different people asked from one browser.'],
        'burst' => ['Many visitors at once', 'One of their links got more visitors in an hour than is normal.'],
        'suspended' => ['Account is stopped', 'SRE stopped this account.'],
        'disputed' => ['Payment is disputed', 'A bank asks for the payment back.'],
        'known' => ['The agent knew this buyer', 'The buyer wrote to this agent before they opened the shared link.'],
        'nobody' => ['Nobody earned it', 'Nobody did marketing that counts. Divide it equally among people whose link was opened and community groups near the home, or look again for people who shared.'],
        'buyer' => ['Who bought it?', 'People came through shared links, but nobody is marked as the buyer.'],
    ];

    public function __construct(private readonly ShareTrail $trail, private readonly AgencyDirectory $directory, private readonly Settings $settings) {}

    /**
     * @param  list<int>  $people  members who asked, came or bought through this person
     * @return list<string>
     */
    public function look(Reward $reward, Source $source, bool $own = false, array $people = [], bool $known = false): array
    {
        $user = $reward->user;

        if ($user === null) {
            return $source->is_disputed ? ['disputed'] : [];
        }

        $others = array_values(array_unique(array_filter([$source->user_id, ...$people])));
        $phones = $user->phone === null ? collect() : User::query()->whereKey($others)->where('phone', $user->phone)->whereKeyNot($user->id)->pluck('id');
        $sharer = $reward->who === Who::Sharer;

        return array_keys(array_filter([
            'own' => $own || in_array($user->id, $others, true),
            'known' => $known,
            'device' => array_intersect($this->trail->sharesDeviceWith($user->id), $others) !== [],
            'phone' => $phones->isNotEmpty(),
            'agency' => ! $sharer && $source->agency_id !== null && array_key_exists($user->id, $this->directory->everyone($source->agency_id)),
            'repeated' => $sharer && $this->trail->peoplePerDevice($user->id) >= (int) $this->settings->get('rewards.device-people'),
            'burst' => $sharer && $this->trail->busiestHour($user->id) > (int) $this->settings->get('rewards.hour-people'),
            'suspended' => $user->suspended_at !== null,
            'disputed' => $source->is_disputed,
        ]));
    }
}
