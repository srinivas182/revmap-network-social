<?php

declare(strict_types=1);

namespace App\Modules\Sellers;

use App\Platform\Answers\Asker;
use App\Platform\Answers\Found;
use App\Platform\Answers\ProvidesAnswers;
use App\Platform\Features\Features;
use Illuminate\Support\Str;

/** "Can I sell without an agent?" */
final readonly class SellerAnswers implements ProvidesAnswers
{
    public function __construct(private Features $features) {}

    public function about(): string
    {
        return 'help';
    }

    public function look(string $question, Asker $asker): ?Found
    {
        $words = Str::lower($question);

        if ($this->features->enabled('module.sellers', $asker->user) && preg_match('/\b(rent|lease|let)\s+(out\s+)?(my|our)\b|\brent(ing)?\s+out\b|\blandlord\b/', $words) === 1) {
            return new Found('Add your home, and choose Rent. Type the rent you hope for and the day it is free. Then ask up to '.Desk::MOST.' agents what they charge to find a tenant and to look after the home, compare the cost of a year, and choose one. The agent lists it, writes the lease and sends the bond. You pay SRE nothing.', 60, steps: [['kind' => 'link', 'label' => 'Add my home for rent', 'href' => '/sell/cards/new']]);
        }

        if (! $this->features->enabled('module.sellers', $asker->user) || preg_match('/\b(sell|selling)\b/', $words) !== 1 || preg_match('/\b(my|our|a|the)?\s*(home|house|unit|apartment|property|land)\b|\bagent\b|\bmyself\b|\bprivately\b/', $words) !== 1) {
            return null;
        }

        $start = ['kind' => 'link', 'label' => 'Start with my home', 'href' => '/sell'];

        if (preg_match('/\b(without|no|alone|myself|privately|yourself|by owner)\b/', $words) === 1) {
            $open = $this->features->enabled('sellers.alone', $asker->user) ? StateRule::query()->where('is_open', true)->orderBy('state')->pluck('state')->all() : [];

            return new Found($open === [] ? 'Selling without an agent is not open here yet. You can still add your home, ask up to '.Desk::MOST.' agents what they charge, and compare the whole cost.' : 'Yes, in '.implode(', ', $open).'. You show that the home is yours, a person at SRE checks it, you tick the steps for your state, and choose a package. A conveyancer or lawyer makes the contract. SRE never holds the deposit. This is general information, not legal advice.', 72, steps: [$start]);
        }

        return new Found('Add your home as a private card; only you see it. Then ask up to '.Desk::MOST.' agents what they charge, compare the whole cost, and choose. While your home is for sale you see how many people look, ask and visit, and you get a short report each Monday.', 62, steps: [$start]);
    }
}
