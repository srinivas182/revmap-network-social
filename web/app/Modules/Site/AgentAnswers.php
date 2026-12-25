<?php

declare(strict_types=1);

namespace App\Modules\Site;

use App\Modules\People\Contracts\PublicPeople;
use App\Modules\Search\Contracts\HomeLists;
use App\Platform\Answers\Fact;
use App\Platform\Answers\Found;
use Illuminate\Support\Str;

/** Questions on the page of an agent: who they are, and the homes they have. */
final readonly class AgentAnswers
{
    public function __construct(private PublicPeople $people, private HomeLists $homes) {}

    public function look(string $question, int $id): ?Found
    {
        $agent = $this->people->agents([$id])[$id] ?? null;
        $text = Str::lower($question);

        // "Sell my home" is about their own home, and "3 beds in Lara" is a search.
        if ($agent === null || preg_match('/\b(my|our|sre|social real estate|crm|account)\b/', $text) === 1) {
            return null;
        }

        $first = Str::before($agent['name'], ' ');
        $counts = $this->homes->counts('agent', $id);
        $agency = $agent['agencyId'] === null ? null : ($this->people->agencies([$agent['agencyId']])[$agent['agencyId']]['name'] ?? null);
        $fact = new Fact($agent['name'], implode('. ', array_filter([
            "{$agent['name']} is a real estate agent".($agency === null ? '' : " at {$agency}"), $agent['headline'], $agent['about'], "Homes for sale now: {$counts['buy']}. For rent: {$counts['rent']}. Sold in the last 12 months: {$counts['sold']}. Let: {$counts['let']}",
        ])), "/agent/{$agent['slug']}");
        $isHomes = preg_match('/\b(what|which|show|any|how many)\b.*\b(sell\w*|sold|homes?|houses?|listings?|have|rent\w*)\b/', $text) === 1 && preg_match('/\b(bed\w*|under|over|in [a-z]+)\b|\$/', $text) === 0;

        if (! $isHomes) {
            return new Found(facts: [$fact]);
        }

        $isSold = preg_match('/\bsold\b/', $text) === 1;
        $cards = $this->homes->of('agent', $id, $isSold ? ['sold'] : ['buy', 'rent'], 4);
        $words = $isSold ? "{$first} sold {$counts['sold']} ".Str::plural('home', $counts['sold']).' in the last 12 months.' : "{$first} has {$counts['buy']} ".Str::plural('home', $counts['buy'])." for sale and {$counts['rent']} for rent.";

        return new Found($words, 66, [$fact], homes: array_map(fn (array $one): array => ['photo' => $one['photos'][0] ?? null] + array_intersect_key($one, array_flip(['id', 'slug', 'address', 'price', 'beds', 'baths', 'cars', 'kind', 'statusLabel'])), $cards));
    }
}
