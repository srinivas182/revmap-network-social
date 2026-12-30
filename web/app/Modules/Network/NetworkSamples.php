<?php

declare(strict_types=1);

namespace App\Modules\Network;

use App\Models\User;
use App\Modules\People\Contracts\Faces;
use App\Modules\People\Contracts\Memberships;
use App\Platform\Roles\Role;
use App\Platform\Samples\AddsSamples;
use App\Platform\Samples\Cast;
use App\Platform\Samples\ProvidesSamples;
use App\Platform\Samples\StockPhoto;
use Illuminate\Support\Facades\DB;

/** A made-up network, so a tester opens a tree with people in it: three levels under the Socialiser, and a few under the agent and the agency. */
final readonly class NetworkSamples implements AddsSamples, ProvidesSamples
{
    /** The email, the name, the role, who brought them, and how many days ago. */
    private const PEOPLE = [
        ['net1', 'Ava Morris', Role::Socialiser, 'socialiser', 74], ['net2', 'Ethan Clark', Role::Buyer, 'socialiser', 61], ['net3', 'Isla Turner', Role::Seller, 'socialiser', 45], ['net4', 'Lucas Webb', Role::Buyer, 'socialiser', 33], ['net5', 'Amelia Scott', Role::Socialiser, 'socialiser', 20], ['net6', 'Henry Fox', Role::Buyer, 'socialiser', 9], ['net7', 'Ruth Palmer', Role::Seller, 'socialiser', 2],
        ['net8', 'Oscar Dean', Role::Buyer, 'net1', 58], ['net9', 'Lily Grant', Role::Socialiser, 'net1', 41], ['net10', 'Max Porter', Role::Seller, 'net1', 26], ['net11', 'Zara Khan', Role::Buyer, 'net5', 12], ['net12', 'Theo Marsh', Role::Buyer, 'net9', 24], ['net13', 'Ella Burns', Role::Buyer, 'net9', 8],
        ['net14', 'Jack Wood', Role::Buyer, 'agent', 52], ['net15', 'Chloe Hunt', Role::Seller, 'agent', 30], ['net16', 'Sam Lyons', Role::Buyer, 'agent', 6], ['net17', 'Nora Field', Role::Seller, 'agency', 40], ['net18', 'Ben Cole', Role::Buyer, 'agency', 15], ['net19', 'Ivy Lane', Role::Socialiser, 'agency', 4], ['net20', 'Finn Shaw', Role::Buyer, 'buyer', 11], ['net21', 'Eva Ross', Role::Buyer, 'community', 18], ['net22', 'Tom Hale', Role::Socialiser, 'community', 7],
    ];

    /** Above the seller and the agent, the nearest one first: who introduced them, and five levels. So a tester can follow every commission. */
    private const LINE = ['line1' => 'Pia Introducer', 'line2' => 'Lia Level One', 'line3' => 'Luca Level Two', 'line4' => 'Lara Level Three', 'line5' => 'Leon Level Four', 'line6' => 'Lucy Level Five'];

    /** Stock photos of models. The others have none, as in real life. */
    private const FACES = [
        'net17' => '1438761681033-6461ffad8d80', 'net18' => '1500648767791-00dcc994a43e', 'net19' => '1534528741775-53994a69daeb', 'net1' => '1494790108377-be9c29b29330', 'net2' => '1507003211169-0a1dd7228f2d', 'net3' => '1544005313-94ddf0286df2', 'net4' => '1506794778202-cad84cf45f1d', 'net14' => '1472099645785-5658abf4ff4e',
    ];

    public function __construct(private Memberships $memberships, private Faces $faces) {}

    public function order(): int
    {
        return 70;
    }

    public function samples(Cast $cast): void {}

    public function add(): void
    {
        $at = fn (string $key): ?int => User::query()->where('email', $key.Cast::DOMAIN)->value('id');

        $at('net1') === null && DB::transaction(function () use ($at): void {
            foreach (self::PEOPLE as [$key, $name, $role, $by, $days]) {
                $user = new User(['name' => $name, 'email' => $key.Cast::DOMAIN]);
                $user->forceFill(['email_verified_at' => now(), 'introduced_by' => $at($by), 'created_at' => now()->subDays($days), 'last_seen_at' => now()->subDays(intdiv($days, 3))])->save();
                $this->memberships->join($user, $role);
            }
        });

        $at('line1') === null && DB::transaction(function () use ($at): void {
            $above = null;

            foreach (array_reverse(self::LINE) as $key => $name) {
                $user = new User(['name' => $name, 'email' => $key.Cast::DOMAIN]);
                $user->forceFill(['email_verified_at' => now(), 'introduced_by' => $above, 'created_at' => now()->subDays(80), 'last_seen_at' => now()->subDay()])->save();
                $this->memberships->join($user, Role::Socialiser);
                $above = $user->id;
            }

            User::query()->whereIn('id', array_filter([$at('seller'), $at('agent')]))->whereNull('introduced_by')->update(['introduced_by' => $above]);
        });

        foreach (self::FACES as $key => $photo) {
            $id = $at($key);

            // The internet may not answer. The next deploy tries again.
            if ($id !== null && $this->faces->of([$id])[$id]['photo'] === null && ($picture = StockPhoto::face($photo)) !== null) {
                rescue(fn () => $this->faces->keep($id, $picture));
            }
        }
    }
}
