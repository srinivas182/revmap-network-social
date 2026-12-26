<?php

declare(strict_types=1);

namespace App\Modules\Campaigns;

use App\Models\User;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Platform\Samples\AddsSamples;
use App\Platform\Samples\Cast;
use App\Platform\Samples\ProvidesSamples;
use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Some campaigns of the made-up agency are on since a month, with numbers to look at. */
final readonly class CampaignsSamples implements AddsSamples, ProvidesSamples
{
    private const ON = ['birthday' => 77, 'bought' => 90, 'sold' => 80, 'visit' => 62, 'anniversary' => 76, 'review' => 60, 'price' => 72, 'season' => 55];

    public function __construct(private AgencyDirectory $directory, private Settings $settings) {}

    public function order(): int
    {
        return 99;
    }

    public function samples(Cast $cast): void
    {
        $this->add();
    }

    public function add(): void
    {
        $this->agency();
        $this->others();
    }

    /** Friends of the made-up seller and buyer, and members who said yes to news. */
    private function others(): void
    {
        $at = fn (string $key): ?User => User::query()->where('email', $key.Cast::DOMAIN)->first();

        foreach (['seller' => ['sale-live' => true, 'sale-sold' => true], 'buyer' => ['move-soon' => true, 'move-day' => true], 'socialiser' => ['joined' => true, 'first-share' => true], 'manager' => ['moved-in' => true, 'lease-soon' => true, 'birthday' => true]] as $key => $campaigns) {
            $user = $at($key);

            if ($user === null || Runs::query()->where('user_id', $user->id)->exists()) {
                continue;
            }

            $agency = $key === 'manager' ? ($this->directory->of($user->id)[0] ?? null) : null;

            foreach (array_keys($campaigns) as $campaign) {
                Runs::query()->create(['agency_id' => $agency, 'user_id' => $user->id, 'campaign' => $campaign, 'is_on' => true, 'by_user_id' => $user->id, 'turned_on_at' => now()->subDays(9)]);
            }

            foreach (in_array($key, ['seller', 'buyer'], true) ? ['Grandma Rose' => 'yes', 'Uncle Pete' => 'yes', 'Zoe Hall' => 'yes', 'Sam Bird' => 'asked', 'Kim Fox' => 'no'] : [] as $name => $said) {
                $email = Str::slug($name, '.').".{$key}@example.test";
                Friend::query()->create(['user_id' => $user->id, 'name' => $name, 'email' => $email, 'person' => Sender::person($email), 'token' => Str::random(40), 'said_yes_at' => $said === 'yes' ? now()->subDays(8) : null, 'said_no_at' => $said === 'no' ? now()->subDays(8) : null]);
            }

            $key === 'buyer' && DB::table('campaign_moves')->insert(['user_id' => $user->id, 'moves_on' => today()->addDays(12)->toDateString(), 'address' => Crypt::encryptString('9 Example Court, Torquay VIC 3228'), 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function agency(): void
    {
        $owner = User::query()->where('email', 'agency'.Cast::DOMAIN)->first();
        $agency = $owner === null ? null : ($this->directory->of($owner->id)[0] ?? null);

        if ($agency === null || Runs::query()->where('agency_id', $agency)->exists()) {
            return;
        }

        $this->settings->get('campaigns.advice') === null && $this->settings->set('campaigns.advice', Cast::APPROVED, 'Test server');
        $team = array_keys($this->directory->team($agency));
        $rows = [];

        foreach (self::ON as $campaign => $opened) {
            Runs::query()->create(['agency_id' => $agency, 'campaign' => $campaign, 'is_on' => true, 'by_user_id' => $owner->id, 'turned_on_at' => now()->subDays(30)]);

            for ($at = 0; $at < ($campaign === 'visit' ? 44 : 12); $at++) {
                $sent = now()->subDays($at * 7 % 28 + 1)->setTime(23, 5);
                $rows[] = ['scope' => "a:{$agency}", 'campaign' => $campaign, 'occasion' => "sample.{$at}", 'person' => hash('sha256', "{$campaign}.{$at}"), 'agent_id' => $team[$at % max(1, count($team))] ?? null, 'token' => Str::random(40), 'sent_at' => $sent, 'opened_at' => $at * 37 % 100 < $opened ? $sent->addHours(2) : null, 'clicked_at' => $campaign === 'visit' && $at % 4 === 0 ? $sent->addHours(3) : null];
            }
        }

        DB::table('campaign_sends')->insert($rows);
    }
}
