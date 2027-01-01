<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Models\User;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Notifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** What the fee brought: who looked, who went to the owner's page, and which stays came of it. Real numbers, also when they are small. */
final readonly class Numbers
{
    public function __construct(private Notifier $notifier) {}

    /**
     * @param  list<int>  $ids
     * @return array{seen: int, went: int, stays: int, nights: int, worth: int}
     */
    public function between(array $ids, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $days = DB::table('stay_days')->whereIn('stay_id', $ids)->whereBetween('day', [$from->toDateString(), $to->toDateString()])->selectRaw('coalesce(sum(seen), 0) as seen, coalesce(sum(went), 0) as went')->first();
        $trips = DB::table('stay_trips')->whereIn('stay_id', $ids)->where('status', 'confirmed')->whereBetween('decided_at', [$from->startOfDay(), $to->endOfDay()])->selectRaw('count(*) as stays, coalesce(sum(leave - arrive), 0) as nights, coalesce(sum(total), 0) as worth')->first();

        return ['seen' => (int) ($days->seen ?? 0), 'went' => (int) ($days->went ?? 0), 'stays' => (int) ($trips->stays ?? 0), 'nights' => (int) ($trips->nights ?? 0), 'worth' => (int) ($trips->worth ?? 0)];
    }

    /**
     * @param  list<int>  $ids
     * @return list<array{day: string, seen: int, went: int}> every day, also those with nothing
     */
    public function days(array $ids, int $many = 30): array
    {
        $first = Nights::today()->subDays($many - 1);
        $found = DB::table('stay_days')->whereIn('stay_id', $ids)->where('day', '>=', $first->toDateString())->groupBy('day')->selectRaw('day, sum(seen) as seen, sum(went) as went')->get()->keyBy('day');
        $days = [];

        for ($one = 0; $one < $many; $one++) {
            $day = $first->addDays($one)->toDateString();
            $days[] = ['day' => $day, 'seen' => (int) ($found->get($day)->seen ?? 0), 'went' => (int) ($found->get($day)->went ?? 0)];
        }

        return $days;
    }

    /** @return list<array{words: string, button: string, href: string}> what would help this home most, the strongest first */
    public function tips(Stay $stay): array
    {
        $tips = [
            [$stay->photos->count() < 10, "It has {$stay->photos->count()} photos. Homes with ten or more tell guests much more.", 'Add photos', "/host/stays/{$stay->id}"],
            [! Calendar::query()->where('stay_id', $stay->id)->exists(), 'No other calendar is connected. Then somebody can ask for nights that are taken elsewhere.', 'Connect one', "/host/calendar?stay={$stay->id}"],
            [! isset($stay->prices['7']) && ! $stay->asks_longer, 'There is no price for a week. Many guests look for seven nights.', 'Add a price', "/host/stays/{$stay->id}"],
            [$stay->cancel === 'none', 'Guests get no money back when they cancel. A kinder rule makes it easier to say yes.', 'Look at the rule', "/host/stays/{$stay->id}"],
            [$stay->pay_link === null && $stay->pays !== 'arrival', 'Guests have no link to pay you at once.', 'Add a link', "/host/stays/{$stay->id}"],
            [blank($stay->guide), 'Write the way in once, and every guest gets it by itself.', 'Write it', '/host/guests'],
        ];

        return array_slice(array_values(array_map(fn (array $one): array => ['words' => $one[1], 'button' => $one[2], 'href' => $one[3]], array_filter($tips, fn (array $one): bool => $one[0]))), 0, 3);
    }

    /** On the second day of a month: what the last one brought. Nobody gets a letter about a month in which the home was not on the site. */
    public function send(): int
    {
        $last = Nights::today()->subMonthNoOverflow();
        [$from, $to] = [$last->startOfMonth(), $last->endOfMonth()];
        $count = 0;

        foreach (User::query()->whereIn('id', Stay::query()->where('status', 'live')->where('live_at', '<=', $to)->select('user_id'))->lazyById(200) as $owner) {
            $stays = Stay::query()->where('user_id', $owner->id)->where('status', 'live')->get();
            $now = $this->between(array_values($stays->modelKeys()), $from, $to);
            $month = $from->format('F');
            $title = "Your stays in {$month}";
            $lines = [number_format($now['seen']).($now['seen'] === 1 ? ' person' : ' people').' looked at '.($stays->count() === 1 ? $stays->first()?->name() : "your {$stays->count()} homes").', and '.number_format($now['went']).' went on to your own page.',
                $now['stays'] === 0 ? 'No guest told us about a booking. Ask your guests to press “I booked this”, then they get the way in from us.' : "{$now['stays']} ".($now['stays'] === 1 ? 'stay' : 'stays').", {$now['nights']} nights".($now['worth'] > 0 ? ', worth $'.number_format($now['worth']).' to you' : '').'.'];
            $this->notifier->tell($owner, new Alert(AlertKind::Stay, "stay-month.{$owner->id}.{$from->format('Y-m')}", $title, $lines[0], '/host/numbers', new Letter($title, $title, $owner->firstName(), $lines, button: 'See the numbers', link: url('/host/numbers'), key: 'stays.news')));
            $count++;
        }

        return $count;
    }
}
