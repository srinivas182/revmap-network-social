<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Modules\Listings\Contracts\PublicHomes;
use App\Platform\Support\HomeTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** What to have ready before a call. Plain rules make it, so it is there at once and costs nothing. */
final readonly class Prep
{
    public function __construct(private PublicHomes $homes) {}

    /** @return array{wants: list<string>, ask: list<string>, offer: string} */
    public function of(Lead $lead): array
    {
        $home = $lead->kind === 'home' && $lead->subject_id !== null ? $this->homes->find($lead->subject_id) : null;
        $visits = $home === null ? [] : ($this->homes->page($home->id)['visits'] ?? []);
        $text = Str::lower((string) $lead->message);
        $says = fn (string $words): bool => preg_match("/\b({$words})\b/", $text) === 1;
        $came = DB::table('lead_events')->where('lead_id', $lead->id)->where('kind', 'visited')->exists();
        $rental = $home?->market === 'rent';
        $ask = match (true) {
            $lead->kind === 'advert' => [$says('when|today|tomorrow|week|month|asap|urgent') ? null : 'When do you need it done?', 'What is the address of the job?', 'Can you send a photo?'],
            $rental => [$says('move|from') ? null : 'When do you want to move in?', 'How long would you like to stay?', $says('pets?|dogs?|cats?') ? 'What kind of pet is it, and how old?' : 'Do you have a pet?'],
            $came => ['What did you like, and what not?', 'What would you need to know to make an offer?', $says('loan|approv\w*|cash|finance') ? null : 'Is your loan approved?'],
            default => [$says('sell\w*|sold|our home') ? 'Where are you up to with selling yours?' : 'Do you have a home to sell first?', $says('loan|approv\w*|cash|finance') ? null : 'Is your loan approved?', 'What other homes have you seen?', 'When would you like to move?'],
        };
        $time = $visits === [] ? null : CarbonImmutable::parse($visits[0]['start'])->setTimezone(HomeTime::zone($home->state))->format('l g:i a');

        return [
            'wants' => array_map(fn (string $one): string => AskController::WANTS[$one] ?? $one, array_values(array_diff($lead->wants, ['question']))),
            'ask' => array_slice(array_values(array_filter($ask)), 0, 3),
            'offer' => match (true) {
                $lead->kind === 'advert' => 'Offer a time to look at the job, and say when they get the price.',
                $came => 'Offer a second visit, or the contract.',
                $time !== null => "Offer the open time on {$time}.",
                $home !== null && in_array($home->market, ['buy', 'rent'], true) => 'Offer a private visit this week.',
                default => 'Offer to show homes that fit.',
            },
        ];
    }
}
