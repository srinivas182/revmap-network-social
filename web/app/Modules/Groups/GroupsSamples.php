<?php

declare(strict_types=1);

namespace App\Modules\Groups;

use App\Models\User;
use App\Modules\Files\Contracts\PictureMaker;
use App\Modules\Ledger\Contracts\Account;
use App\Modules\Ledger\Contracts\Balance;
use App\Modules\Ledger\Contracts\Ledger;
use App\Platform\Samples\Cast;
use App\Platform\Samples\ProvidesSamples;
use App\Platform\Samples\StockPhoto;
use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;

/** A surf club with its page, two managers, supporters and money it raised, and a school that waits for SRE. */
final class GroupsSamples implements ProvidesSamples
{
    public function __construct(private readonly Ledger $ledger, private readonly PictureMaker $pictures, private readonly Settings $settings) {}

    public function order(): int
    {
        return 80;
    }

    public function samples(Cast $cast): void
    {
        $this->settings->set('groups.gift-advice', Cast::APPROVED, 'Test server');
        $club = $this->group('Sample Surf Club Inc', 'Sample Surf Club');
        $photo = StockPhoto::home('1507525428034-b723cf961d3e');
        $club->update(['status' => 'live', 'live_at' => now()->subDays(90), 'page' => [
            'cause' => "We keep the beach safe every summer, from November to Easter. Forty volunteers watch the water, and we teach children to swim in the sea.\n\nOur rescue boat is eighteen years old. A new one is faster, and two people can start it in one minute.",
            'aim' => 'A new rescue boat', 'goal' => 2_000_000, 'suburb' => 'Torquay', 'picture' => $photo === null ? null : $this->pictures->make("people/group-{$club->id}", $photo, ['s' => 480, 'm' => 1400]),
        ]]);

        foreach (['community' => 'manager', 'helper' => 'manager', 'buyer' => 'supporter', 'socialiser' => 'supporter'] as $key => $role) {
            $club->people()->create(['user_id' => $cast->person($key)->id, 'role' => $role, 'status' => 'active', 'is_first' => $role === 'manager', 'is_shown' => true, 'since' => now()->subDays(90)]);
        }

        foreach ([80 => 379_000, 45 => 252_000, 12 => 316_000] as $days => $cents) {
            $this->travel($days, fn () => $this->ledger->stand("correction:sample-group-{$days}", [new Balance(Account::Ready, $cents, $club->account_id, 'A shared home was sold'), new Balance(Account::Sre, -$cents)], 'correction', 'A shared home was sold'));
        }

        // Work for HQ: a page that waits for a yes.
        $school = $this->group('Sample Primary School Parents Association', 'Sample Primary School');
        $school->people()->create(['user_id' => $cast->person('helper')->id, 'role' => 'manager', 'status' => 'active', 'is_first' => true, 'since' => now()->subDays(3)]);
        $school->update(['sent_at' => now()->subHours(6), 'sent_by' => $cast->person('helper')->id, 'draft' => ['name' => 'Sample Primary School', 'cause' => "Three hundred children play here every day. In February the metal is too hot to touch.\n\nWe want a big shade over the playground before next summer.", 'aim' => 'Shade over the playground', 'goal' => 1_500_000, 'suburb' => 'Lara', 'picture' => null]]);
    }

    private function group(string $legal, string $name): Group
    {
        $account = new User(['name' => $legal, 'email' => 'group-'.Str::lower(Str::random(16)).'@groups.invalid']);
        $account->forceFill(['is_group' => true])->save();

        return Group::query()->create(['account_id' => $account->id, 'legal_name' => $legal, 'abn' => $name === 'Sample Surf Club' ? '51824753556' : '53004085616', 'name' => $name]);
    }

    private function travel(int $days, callable $do): void
    {
        Date::setTestNow(now()->subDays($days));

        try {
            $do();
        } finally {
            Date::setTestNow();
        }
    }
}
