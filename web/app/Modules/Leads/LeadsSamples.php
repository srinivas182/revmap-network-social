<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Platform\Samples\Cast;
use App\Platform\Samples\ProvidesSamples;
use Illuminate\Support\Facades\DB;

/** Questions of the last weeks for agents and the advertiser, in every stage. */
final class LeadsSamples implements ProvidesSamples
{
    private const NAMES = ['Ben Walker', 'Chloe Martin', 'Jack Wilson', 'Amelia Clark', 'Noah Davis', 'Ruby Evans', 'Leo Harris', 'Zoe Kelly', 'Sam Turner', 'Ella Young', 'Finn Scott', 'Isla Grant'];

    private const ASKED = [['Can I see it on Saturday morning?', ['visit']], ['My loan is ready. What is the price guide?', ['price']], ['Is the shed included in the sale?', ['question']], ['Could you send me the contract, please?', ['contract']]];

    private const MOVES = ['How much for a two-bedroom flat, from Geelong to Torquay?', 'Can you move a piano up one floor?', 'We need boxes too. What does a house with three bedrooms cost?'];

    public function __construct(private readonly Intake $intake) {}

    public function order(): int
    {
        return 60;
    }

    public function samples(Cast $cast): void
    {
        $homes = array_values(array_filter($cast->homes, fn (array $home): bool => $home['live']));
        $buyer = $cast->person('buyer');

        foreach ([1, 3, 5, 9, 20, 30, 50, 70, 95, 130, 170, 220, 280, 340, 400, 480, 560, 640] as $at => $hours) {
            [$words, $wants] = self::ASKED[$at % 4];
            $this->lead('home', $homes[$at % count($homes)]['id'], $at, $hours, $words, $wants, $at === 0 ? ['name' => $buyer->name, 'email' => $buyer->email] : []);
        }

        foreach ([2, 26, 60, 120, 200, 300, 420, 540] as $at => $hours) {
            $this->lead('advert', $cast->adverts[$at % count($cast->adverts)], 30 + $at, $hours, self::MOVES[$at % 3], [], []);
        }
    }

    /**
     * @param  list<string>  $wants
     * @param  array<string, string>  $who
     */
    private function lead(string $kind, int $id, int $at, int $hours, string $words, array $wants, array $who): void
    {
        $target = Target::find($kind, $id);

        if ($target === null) {
            return;
        }

        $lead = $this->intake->take($target, ['name' => self::NAMES[$at % 12], 'email' => "lead{$at}".Cast::DOMAIN, 'phone' => '0400 555 '.str_pad((string) (100 + $at), 3, '0', STR_PAD_LEFT), 'message' => $words, 'wants' => $wants, ...$who], null);
        $came = now()->subHours($hours);
        DB::table('leads')->where('id', $lead->id)->update(['created_at' => $came, 'moved_at' => $came]);
        DB::table('lead_events')->where('lead_id', $lead->id)->update(['created_at' => $came]);

        // The newest wait for an answer. The others went on.
        if ($hours < 6) {
            return;
        }

        $stages = Board::stages($lead->board)->values();
        $stage = $stages[1 + $at % ($stages->count() - 1)] ?? $stages->firstOrFail();
        $answered = $came->addMinutes(20 + $at * 13 % 200);
        $lead->note('call', 'Spoke for ten minutes. Very interested.', $target->tell);
        $lead->note('moved', $stage->name, $target->tell);
        DB::table('lead_events')->where('lead_id', $lead->id)->whereIn('kind', ['call', 'moved'])->update(['created_at' => $answered]);
        $lead->forceFill(['stage_id' => $stage->id, 'answered_at' => $answered, 'moved_at' => $answered, ...$stage->kind === 'open' ? [] : ['ended_at' => $answered->addHours(5), 'value' => $stage->kind === 'won' ? ($kind === 'home' ? 680_000 : 650) : null, 'lost_why' => $stage->kind === 'lost' ? 'Chose someone else' : null]])->save();
    }
}
