<?php

declare(strict_types=1);

namespace App\Modules\Sellers;

use App\Platform\Samples\Cast;
use App\Platform\Samples\ProvidesSamples;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** A seller who follows the sale of one home with an agent, and compares three agents for another. */
final class SellersSamples implements ProvidesSamples
{
    public function __construct(private readonly Desk $desk) {}

    public function order(): int
    {
        return 65;
    }

    public function samples(Cast $cast): void
    {
        StateRule::query()->update(['is_open' => true, 'lawyer' => Cast::APPROVED, 'lawyer_on' => today()->toDateString()]);
        $seller = $cast->person('seller');
        $agent = $cast->person('agent');
        $home = $cast->home('agent');

        $sale = $this->card($seller->id, $home['number'], $home['street'], $home['suburb'], $home['postcode'], $home['price'] ?? 800_000, ['way' => 'agent', 'listing_id' => $home['id']]);
        $this->desk->link($home['id'], $seller->id);
        DB::table('seller_homes')->updateOrInsert(['listing_id' => $home['id']], ['may_read' => true, 'note' => 'Two families come back on Saturday. I call you after the open home.', 'note_by' => $agent->id, 'note_at' => now()->subDay()]);
        $this->ask($sale, $cast, 'agent', ['status' => 'chosen', 'percent' => 2.0, 'marketing' => 3000, 'days' => 90, 'answered_at' => now()->subDays(40), 'chosen_at' => now()->subDays(38), 'stays_until' => today()->addDays(52), 'listing_id' => $home['id']]);

        foreach (range(5, 1) as $week) {
            $numbers = ['people' => 190 - $week * 9, 'peopleBefore' => 170 - $week * 9, 'questions' => 8 - $week, 'questionsBefore' => 5, 'shares' => 7 - $week, 'brought' => 16 - $week * 2, 'savesAll' => 40 - $week * 5, 'saves' => 8 - $week, 'bookedAll' => 14 - $week, 'booked' => 3, 'cameAll' => 9, 'came' => 2, 'liked' => 4, 'waiting' => $week === 1 ? 2 : 0, 'openTimes' => 1, 'photos' => 5, 'days' => 37 - 7 * $week];
            Report::query()->create(['listing_id' => $home['id'], 'week' => CarbonImmutable::today()->startOfWeek()->subWeeks($week), 'numbers' => $numbers, 'advice' => Numbers::advice($numbers, false), 'note' => $week === 1 ? 'Two families come back on Saturday.' : null, 'sent' => 1]);
        }

        $next = $this->card($seller->id, '27', 'Sample Parade', 'Lara', '3212', 720_000, ['costs' => ['lawyer' => 1400, 'photos' => 450]]);
        $this->ask($next, $cast, 'agent', ['status' => 'answered', 'percent' => 2.0, 'marketing' => 3200, 'days' => 60, 'answer' => 'I sold four homes near you this year. Two open homes each week, and I call you every Friday.', 'answered_at' => now()->subHours(3)]);
        $this->ask($next, $cast, 'agent2', ['status' => 'answered', 'percent' => 1.8, 'marketing' => 2900, 'days' => 60, 'answer' => 'I live two streets away, and I know what buyers ask here.', 'answered_at' => now()->subHours(6)]);
        $this->ask($next, $cast, 'agency2', ['status' => 'answered', 'fixed' => 11_900, 'marketing' => 2500, 'days' => 45, 'answer' => 'One clear fee, and no surprise at the end.', 'answered_at' => now()->subHours(8)]);

        // Work for HQ: papers that wait for a yes.
        $this->card($cast->person('helper')->id, '41', 'Test Street', 'Geelong', '3220', 650_000, [], 'waiting');
    }

    /** @param array<string, mixed> $more */
    private function card(int $user, string $number, string $street, string $suburb, string $postcode, int $hope, array $more, string $papers = 'ok'): Card
    {
        $card = Card::query()->create(['user_id' => $user, 'category' => 'House', 'street_number' => $number, 'street' => $street, 'suburb' => $suburb, 'state' => 'VIC', 'postcode' => $postcode, 'beds' => 4, 'baths' => 2, 'cars' => 2, 'land_m2' => 640, 'hope' => $hope, 'sell_when' => 'now', ...$more]);
        $path = 'proofs/'.Str::random(40);
        Storage::disk('local')->put($path, encrypt('%PDF-1.4 sample', false));
        $card->proofs()->create([
            'user_id' => $user, 'relation' => 'owner', 'files' => [['path' => $path, 'name' => 'rates notice.pdf', 'mime' => 'application/pdf', 'size' => 48_210]], 'signed_words' => "I may sell {$card->address()}. What I send is true, and I tell Social Real Estate when it changes.",
            'signed_by' => 'Sample', 'status' => $papers, 'decided_at' => $papers === 'ok' ? now()->subDay() : null,
        ]);

        return $card;
    }

    /** @param array<string, mixed> $with */
    private function ask(Card $card, Cast $cast, string $agent, array $with): void
    {
        $card->asks()->create(['user_id' => $card->user_id, 'agent_id' => $cast->person($agent)->id, 'agency_id' => $cast->agencies[$agent === 'agency2' ? 'agency2' : 'agency'], 'contact' => ['name' => 'Grace Nolan', 'email' => 'seller'.Cast::DOMAIN, 'phone' => '0400 555 900'], 'agreed' => 'Sample', ...$with]);
    }
}
