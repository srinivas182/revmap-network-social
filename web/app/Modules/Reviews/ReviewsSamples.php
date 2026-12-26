<?php

declare(strict_types=1);

namespace App\Modules\Reviews;

use App\Models\User;
use App\Modules\Search\Contracts\HomeLists;
use App\Platform\Samples\AddsSamples;
use App\Platform\Samples\Cast;
use App\Platform\Samples\ProvidesSamples;
use Illuminate\Support\Str;

/** Reviews of two agents, one that waits for SRE, one complaint, and one that the buyer can still write. */
final readonly class ReviewsSamples implements AddsSamples, ProvidesSamples
{
    private const SAID = [
        [200, 'Priya Nair', 'sold', 5, ['fast', 'informed', 'result'], true, 'We always knew what came next. A call every Friday, also when there was no news.', 'Thank you, Priya. Your garden did half of the work.'],
        [171, 'Tom Reed', 'bought', 4, ['honest', 'area'], true, 'Told us about the drain before we asked. The paperwork took a little long.', null],
        [140, 'Grace Kelly', 'sold', 5, ['honest', 'result', 'easy'], true, 'Sold in 19 days, and the price range at the start was right.', 'It was a pleasure, Grace.'],
        [96, 'Daniel Wu', 'visited', 3, ['easy'], null, 'Friendly at the open home. I waited three days for an answer about the fence.', null],
        [61, 'Ana Bell', 'bought', 5, ['fast', 'informed', 'area'], true, 'Our first home. Every question got an answer, even the silly ones.', 'No question was silly, Ana. Enjoy the balcony.'],
        [33, 'Peter Novak', 'sold', 2, [], false, 'The photos were good, but I had to call myself to hear what buyers said.', null],
        [9, 'Sofia Costa', 'bought', 5, ['fast', 'easy', 'result'], true, null, null],
    ];

    public function __construct(private HomeLists $lists) {}

    public function order(): int
    {
        return 95;
    }

    public function samples(Cast $cast): void
    {
        $this->add();
    }

    public function add(): void
    {
        $person = fn (string $key): ?User => User::query()->where('email', $key.Cast::DOMAIN)->first();
        [$agent, $other, $buyer] = [$person('agent'), $person('agent2'), $person('buyer')];

        if ($agent === null || $other === null || $buyer === null || Review::query()->where('agent_id', $agent->id)->exists()) {
            return;
        }

        $done = $this->lists->of('agent', $agent->id, ['sold', 'let'], 8);

        foreach (self::SAID as $at => [$days, $name, $how, $stars, $good, $again, $words, $reply]) {
            $home = $done === [] ? null : $done[$at % count($done)];
            $this->review($agent->id, $home['id'] ?? null, $days, $name, How::from($how), $stars, ['good' => $good, 'again' => $again, 'words' => $words, 'reply' => $reply, 'replied_at' => $reply === null ? null : now()->subDays($days - 2)]);
        }

        $second = $other->id;
        $this->review($second, null, 80, 'Liam Hart', How::Sold, 5, ['good' => ['result'], 'again' => true, 'words' => 'Clear, calm and on time.']);
        $this->review($second, null, 25, 'Zoe Adams', How::Visited, 4, ['good' => ['area'], 'words' => 'Knew every street around the school.']);

        // Work for HQ: a phone number in the words, and a complaint by the agent.
        $this->review($second, null, 1, 'Max Stone', How::Bought, 4, ['status' => 'waiting', 'why' => 'There is a phone number in it.', 'words' => 'Great help. Call me on 0400 555 010 if you want to know more.']);
        Review::query()->where(['agent_id' => $agent->id, 'stars' => 2])->sole()->complaints()->create(['user_id' => $agent->id, 'by_agent' => true, 'reason' => 'untrue', 'words' => 'I called four times. I have the list of calls.']);

        // The buyer met this agent and can write now.
        Ask::query()->firstOrCreate(['agent_id' => $agent->id, 'person_id' => $buyer->id], ['token' => Str::random(40), 'how' => How::Visited, 'listing_id' => $this->lists->of('agent', $agent->id, ['buy'], 1)[0]['id'] ?? null, 'happened_at' => now()->subDays(4)]);
    }

    /** @param array<string, mixed> $more */
    private function review(int $agentId, ?int $homeId, int $days, string $name, How $how, int $stars, array $more): void
    {
        $at = now()->subDays($days);
        $ask = Ask::query()->create(['token' => Str::random(40), 'agent_id' => $agentId, 'email' => Str::slug($name).Cast::DOMAIN, 'name' => $name, 'listing_id' => $homeId, 'how' => $how, 'sent_at' => $at->subDays(2), 'happened_at' => $at->subDays(5)]);
        $review = new Review(['ask_id' => $ask->id, 'agent_id' => $agentId, 'listing_id' => $homeId, 'how' => $how, 'name' => Desk::short($name), 'suburb' => null, 'stars' => $stars, 'status' => 'live', ...$more]);
        $review->created_at = $at;
        $review->save();
    }
}
