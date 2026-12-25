<?php

declare(strict_types=1);

namespace App\Modules\Sellers;

use App\Models\User;
use App\Modules\Listings\Contracts\HomeViews;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Listings\Contracts\OwnerHomes;
use App\Modules\Listings\Contracts\SoldHome;
use App\Modules\People\Contracts\PublicPeople;
use App\Platform\Features\Features;
use App\Platform\Helper\Made;
use App\Platform\Helper\ProvidesHelp;
use App\Platform\Helper\Sign;
use App\Platform\Helper\Topic;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use Carbon\CarbonImmutable;

/** For someone who sells: their own home in plain words, what to ask the agent, and a message to send. Only numbers of their own home are used. */
final readonly class SellersHelp implements ProvidesHelp
{
    public function __construct(private Features $features, private OwnerHomes $homes, private Numbers $numbers, private HomeViews $views, private OpenTimes $times, private PublicPeople $people) {}

    public function signs(User $user, RoleContext $role): array
    {
        $signs = [];

        foreach ($this->mine($user, $role) as $home) {
            $now = $this->numbers($home);
            $proof = [['People in 7 days', (string) $now['people']], ['The 7 days before', (string) $now['peopleBefore']], ['Questions', (string) $now['questions']]];
            $link = "/sell/homes/{$home->id}";
            $now['waiting'] > 0 && $signs[] = new Sign("seller.{$home->id}.waiting", $now['waiting'] === 1 ? 'Someone waits for an answer' : "{$now['waiting']} people wait for an answer", $home->byOwner ? "They asked about {$home->address}. A fast answer keeps a buyer." : "They asked about {$home->address}. Ask your agent when they call back.", [['Waiting', (string) $now['waiting']], ['Questions so far', (string) $now['all']]], $home->byOwner ? '/leads' : $link, tone: 'warn', priority: 2);
            $now['peopleBefore'] >= 20 && $now['people'] * 10 < $now['peopleBefore'] * 7 && $signs[] = new Sign("seller.{$home->id}.fewer", 'Fewer people looked this week', "That is normal after the first weeks. A new first photo of {$home->address} can help.", $proof, $link, priority: 4);
            $now['people'] >= 40 && $now['questions'] === 0 && $signs[] = new Sign("seller.{$home->id}.silent", 'Many people looked, and nobody asked', "Look at the first photo, the headline and the price of {$home->address} with fresh eyes.", $proof, $link, tone: 'warn', priority: 3);
            $now['openTimes'] === 0 && $now['days'] > 3 && $signs[] = new Sign("seller.{$home->id}.no-time", 'Buyers see no open time', $home->byOwner ? "Add one for {$home->address}." : "Ask your agent for the next open time of {$home->address}.", [['Open times ahead', '0'], ['Days on the site', (string) $now['days']]], $link, priority: 3);
        }

        return $signs;
    }

    public function topics(User $user, RoleContext $role): array
    {
        $topics = [];
        $mine = $this->mine($user, $role);

        foreach ($mine as $home) {
            $of = count($mine) > 1 ? ": {$home->address}" : '';
            $topics[] = new Topic("seller.progress.{$home->id}", "How is my home doing?{$of}", 'In plain words, from the numbers of your own home', fn (): Made => $this->progress($home));

            if (! $home->byOwner && $home->agentId !== null) {
                $topics[] = new Topic("seller.questions.{$home->id}", "What should I ask my agent?{$of}", 'Good questions for your next talk', fn (): Made => new Made("Ask your agent:\n- ".implode("\n- ", $this->questions($this->numbers($home))), 'Put these questions in a good order, the most useful first, and make each one easy to say out loud. Keep every number. Start each line with a dash. Add nothing new.', words: 110, links: [['label' => 'See my home', 'href' => "/sell/homes/{$home->id}"]]));
                $topics[] = new Topic("seller.message.{$home->id}", "Write to my agent{$of}", 'A short message you can change and send', fn (): Made => $this->message($user, $home));
            }
        }

        return $topics;
    }

    private function progress(SoldHome $home): Made
    {
        $now = $this->numbers($home);
        $some = fn (int $count, string $one, string $many): string => $count === 0 ? "No {$many}" : ($count === 1 ? "1 {$one}" : "{$count} {$many}");
        $change = match (true) {
            $now['peopleBefore'] === 0 => '', $now['people'] > $now['peopleBefore'] => " That is more than the {$now['peopleBefore']} of the 7 days before.", $now['people'] < $now['peopleBefore'] => " That is fewer than the {$now['peopleBefore']} of the 7 days before.", default => ' That is the same as the 7 days before.',
        };
        $lines = [
            "{$home->address} has been on the site for {$some($now['days'], 'day', 'days')}.", "{$some($now['people'], 'person', 'people')} looked in the last 7 days.{$change}", "{$some($now['questions'], 'person', 'people')} asked in the last 7 days, and {$now['all']} since the start.",
            ($now['booked'] + $now['came'] === 0 ? 'Nobody booked a visit yet.' : "{$now['booked']} booked a visit and {$now['came']} came.").' '.($now['saves'] === 0 ? 'Nobody saved it yet.' : "{$some($now['saves'], 'person', 'people')} saved it."),
        ];
        $next = Numbers::advice([...$now, 'shares' => max(1, $now['shares'])], $home->byOwner);

        return new Made(implode("\n", $lines).($next === [] ? '' : "\n\nWhat can help now:\n- ".implode("\n- ", $next)), 'Explain to the owner how the sale of their home goes. Two short paragraphs: what happened, then what can help now. Do not say if the price is right or when it will sell.', words: 120, never: ['/\bwill sell\b/i'], links: [['label' => 'See the numbers', 'href' => "/sell/homes/{$home->id}"]]);
    }

    /**
     * @param  array<string, int>  $now
     * @return list<string>
     */
    private function questions(array $now): array
    {
        return array_slice(array_keys(array_filter([
            ($now['waiting'] === 1 ? 'One person waits' : "{$now['waiting']} people wait").' for an answer. When do you call them back?' => $now['waiting'] > 0,
            "What did the {$now['came']} people who came say about the home?" => $now['came'] > 1,
            'No open time is listed. When is the next one?' => $now['openTimes'] === 0,
            "{$now['people']} people looked in 7 days and nobody asked. What would you change first: the photo, the headline or the price?" => $now['people'] >= 40 && $now['questions'] === 0,
            'Fewer people looked this week than the week before. What can we do that is new?' => $now['peopleBefore'] >= 20 && $now['people'] * 10 < $now['peopleBefore'] * 7,
            "It has been for sale for {$now['days']} days. What did similar homes do that sold in this time?" => $now['days'] > 30,
            'Which buyers are the most serious, and what holds them back?' => $now['came'] > 0 || $now['booked'] > 0,
            'What do you do for my home this week, and when do we talk again?' => true,
            'What feedback do you hear most often?' => true,
        ])), 0, 5);
    }

    /** The name of the agent stays here; AI reads "Agent 1". */
    private function message(User $user, SoldHome $home): Made
    {
        $agent = $this->people->agents([(int) $home->agentId])[(int) $home->agentId] ?? null;
        $ask = array_slice($this->questions($this->numbers($home)), 0, 2);

        return new Made("Hi Agent 1,\n\nI looked at the numbers of my home.\n".implode("\n", $ask)."\n\nThank you,\nOwner 1", 'Write a short, friendly message from a home owner to their agent, with these questions. At most 70 words. Keep the greeting to Agent 1 and the name Owner 1 at the end.', words: 80, names: ['Agent 1' => $agent === null ? 'there' : explode(' ', $agent['name'])[0], 'Owner 1' => $user->firstName()], isLetter: true, links: [['label' => 'My messages', 'href' => '/messages']]);
    }

    /** @return array<string, int> */
    private function numbers(SoldHome $home): array
    {
        $today = CarbonImmutable::now();

        return [...$this->numbers->now($home->id), 'peopleBefore' => $this->views->between($home->id, $today->subDays(13)->startOfDay(), $today->subDays(7)->endOfDay())['people'], 'openTimes' => count($this->times->next($home->id)), 'photos' => $home->photos, 'days' => $home->daysOn ?? 0];
    }

    /** @return list<SoldHome> */
    private function mine(User $user, RoleContext $role): array
    {
        if ($role->role !== Role::Seller || ! $this->features->enabled('module.sellers', $user)) {
            return [];
        }

        $ids = Seller::query()->where(['user_id' => $user->id, 'status' => 'active'])->limit(5)->pluck('listing_id')->map(fn (mixed $id): int => (int) $id)->all();

        return array_values(array_filter($this->homes->of(array_values($ids)), fn (SoldHome $one): bool => $one->isLive));
    }
}
