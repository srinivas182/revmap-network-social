<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Modules\Search\Contracts\HomeLists;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Who to call first. It counts only what a person did here, never who they are, and always says why. */
final class Score
{
    /** Plain signs in what they wrote. They add a little, and never take away. */
    private const SIGNS = ['pre-approv' => 'Says the loan is approved', 'preapprov' => 'Says the loan is approved', 'finance approved' => 'Says the loan is approved', 'cash buyer' => 'Says they pay cash', 'offer' => 'Writes about an offer', 'as soon as' => 'Is in a hurry', 'urgent' => 'Is in a hurry', 'today' => 'Is in a hurry', 'this week' => 'Is in a hurry'];

    public function __construct(private readonly HomeLists $homes) {}

    /** @return array{score: int, reasons: list<string>} */
    public function of(Lead $lead, int $asked): array
    {
        $score = 15;
        $why = [];
        $add = function (int $points, string $words) use (&$score, &$why): void {
            $score += $points;
            $why[] = $words;
        };

        $lead->phone === null || $add(15, 'Gave a phone number');
        $lead->person_id === null || $add(10, 'Is a member here');
        $lead->person_id !== null && $lead->kind === 'home' && $lead->subject_id !== null && $this->homes->savedBy($lead->person_id, [$lead->subject_id]) !== [] && $add(20, 'Saved this home');
        in_array('visit', $lead->wants, true) && $add(20, 'Wants to see it');
        in_array('call', $lead->wants, true) && $add(25, 'Booked a call');
        in_array('contract', $lead->wants, true) && $add(15, 'Asked for the contract');
        $did = DB::table('lead_events')->where('lead_id', $lead->id)->whereIn('kind', ['visited', 'feedback'])->pluck('words', 'kind');
        $did->has('visited') && $add(20, 'Came to see it');
        Str::startsWith((string) $did->get('feedback'), 'Likes it') && $add(20, 'Likes it');
        $asked > 1 && $add(10, 'Asked '.$asked.' times');
        mb_strlen((string) $lead->message) > 80 && $add(5, 'Wrote a full message');

        $text = Str::lower((string) $lead->message);

        foreach (array_unique(array_values(array_filter(self::SIGNS, fn (string $sign): bool => str_contains($text, $sign), ARRAY_FILTER_USE_KEY))) as $words) {
            $add(10, $words);
        }

        return ['score' => min(100, $score), 'reasons' => $why];
    }
}
