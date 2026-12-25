<?php

declare(strict_types=1);

namespace App\Modules\Sellers;

use App\Modules\Leads\Contracts\LeadFacts;
use App\Modules\Listings\Contracts\HomeViews;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Listings\Contracts\SoldHome;
use App\Modules\Search\Contracts\HomeLists;
use App\Modules\Sharing\Contracts\ShareTrail;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** What happens with one home, in numbers only. Names, emails and phones of buyers stay with the agent. */
final readonly class Numbers
{
    public function __construct(private HomeViews $views, private LeadFacts $leads, private HomeLists $lists, private ShareTrail $trail, private OpenTimes $times) {}

    /** @return array{people: int, questions: int, shares: int, brought: int, saves: int, booked: int, came: int, liked: int, waiting: int, all: int} the last 7 days for people, questions, shares and brought; the rest is ever */
    public function now(int $id): array
    {
        $facts = $this->leads->ofHome($id);
        $from = CarbonImmutable::now()->subDays(6)->startOfDay();
        $shares = $this->trail->ofHome($id, $from);

        return ['people' => $this->views->between($id, $from, CarbonImmutable::now())['people'], 'questions' => $facts['week'], 'shares' => $shares['links'], 'brought' => $shares['people'], 'saves' => $this->lists->saves($id), 'booked' => $facts['booked'], 'came' => $facts['came'], 'liked' => $facts['liked'], 'waiting' => $facts['waiting'], 'all' => $facts['all']];
    }

    /** Writes the report of the week that ended, once. The week before is taken from the last report. */
    public function week(SoldHome $home, CarbonImmutable $monday): Report
    {
        $sunday = $monday->addDays(6)->endOfDay();
        $facts = $this->leads->ofHome($home->id);
        $shares = $this->trail->ofHome($home->id, $monday, $sunday);
        $before = Report::query()->where('listing_id', $home->id)->where('week', '<', $monday->toDateString())->orderByDesc('week')->first();
        $old = $before->numbers ?? [];
        $numbers = [
            'people' => $this->views->between($home->id, $monday, $sunday)['people'], 'peopleBefore' => $this->views->between($home->id, $monday->subWeek(), $monday->subDay())['people'], 'questions' => $facts['weeks'][$monday->toDateString()] ?? 0, 'questionsBefore' => $facts['weeks'][$monday->subWeek()->toDateString()] ?? 0,
            'shares' => $shares['links'], 'brought' => $shares['people'], 'savesAll' => $saves = $this->lists->saves($home->id), 'saves' => max(0, $saves - ($old['savesAll'] ?? 0)), 'bookedAll' => $facts['booked'], 'booked' => max(0, $facts['booked'] - ($old['bookedAll'] ?? 0)), 'cameAll' => $facts['came'], 'came' => max(0, $facts['came'] - ($old['cameAll'] ?? 0)),
            'liked' => $facts['liked'], 'waiting' => $facts['waiting'], 'openTimes' => count($this->times->next($home->id)), 'photos' => $home->photos, 'days' => $home->daysOn ?? 0,
        ];
        $note = DB::table('seller_homes')->where('listing_id', $home->id)->where('note_at', '>=', $monday)->value('note');

        return Report::query()->createOrFirst(['listing_id' => $home->id, 'week' => $monday->toDateString()], ['numbers' => $numbers, 'advice' => self::advice($numbers, $home->byOwner), 'note' => $note]);
    }

    /**
     * Plain rules. They never say what a home is worth.
     *
     * @param  array<string, int>  $now
     * @return list<string>
     */
    public static function advice(array $now, bool $alone): array
    {
        $ask = fn (string $alone_, string $agent): string => $alone ? $alone_ : $agent;

        return array_slice(array_keys(array_filter([
            $ask("Answer {$now['waiting']} ".($now['waiting'] === 1 ? 'person' : 'people').' who wait for you. A fast answer keeps a buyer.', "{$now['waiting']} ".($now['waiting'] === 1 ? 'person waits' : 'people wait').' for an answer. Ask your agent when they call back.') => $now['waiting'] > 0,
            $ask('Add an open time. Buyers cannot see one now.', 'No open time is listed. Ask your agent for the next one.') => $now['openTimes'] === 0 && $now['days'] > 3,
            $ask('Many people looked, and nobody asked. Try another first photo and headline.', 'Many people looked, and nobody asked. Talk with your agent about the first photo and the price.') => $now['people'] >= 40 && $now['questions'] === 0,
            $ask("Add photos. There are {$now['photos']}. Buyers look at them first.", "There are {$now['photos']} photos. Ask your agent for more.") => $now['photos'] < 6,
            'Fewer people looked than the week before. That is normal after the first weeks. A new first photo can help.' => $now['peopleBefore'] >= 20 && $now['people'] * 10 < $now['peopleBefore'] * 7,
            'Share your home with people you know. Nobody shared it this week.' => $now['shares'] === 0,
            'A good week. More people looked than the week before.' => $now['people'] > $now['peopleBefore'] && $now['people'] >= 10,
        ])), 0, 3);
    }
}
