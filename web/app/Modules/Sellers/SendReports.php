<?php

declare(strict_types=1);

namespace App\Modules\Sellers;

use App\Modules\Listings\Contracts\OwnerHomes;
use App\Modules\Listings\Contracts\SoldHome;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Platform\Features\Features;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\URL;

/** Every Monday morning, for each home on the market, to each seller who wants it. No agent has to do anything. */
final class SendReports extends Command
{
    protected $signature = 'sellers:reports';

    protected $description = 'Email the weekly report to sellers';

    public function handle(OwnerHomes $homes, Numbers $numbers, Messenger $messenger, Features $features): int
    {
        if (! $features->enabled('module.sellers') || ! $features->enabled('sellers.report')) {
            return self::SUCCESS;
        }

        $monday = CarbonImmutable::today()->startOfWeek()->subWeek();

        Seller::query()->select('listing_id')->where('status', 'active')->whereNotNull('user_id')->groupBy('listing_id')->orderBy('listing_id')->pluck('listing_id')->chunk(100)->each(function (Collection $ids) use ($homes, $numbers, $messenger, $monday): void {
            foreach ($homes->of(array_values($ids->map(fn (mixed $id): int => (int) $id)->all())) as $home) {
                // A home that came on the market today has nothing to tell yet.
                if (! $home->isLive || ($home->daysOn ?? 0) < 3) {
                    continue;
                }

                $report = $numbers->week($home, $monday);

                if ($report->sent > 0 || ! $messenger->canEmail()) {
                    continue;
                }

                $people = Seller::query()->with('user')->where(['listing_id' => $home->id, 'status' => 'active', 'wants_report' => true])->get();

                foreach ($people as $one) {
                    $one->user === null || $messenger->email($one->user->email, $this->letter($home, $report, $one, $one->user->firstName()));
                }

                $report->update(['sent' => $people->count()]);
            }
        });

        return self::SUCCESS;
    }

    private function letter(SoldHome $home, Report $report, Seller $seller, string $name): Letter
    {
        $now = $report->numbers;
        $say = fn (int $total, string $one, string $many): string => "{$total} ".($total === 1 ? $one : $many);

        return new Letter(
            "Your home this week: {$say($now['people'], 'person', 'people')} looked", 'Your home this week', $name,
            array_values(array_filter([
                $home->address, "{$say($now['people'], 'person', 'people')} looked at the page. The week before: {$now['peopleBefore']}.", "{$say($now['questions'], 'person', 'people')} asked about it, and {$say($now['booked'], 'person', 'people')} booked a visit.",
                "It was shared {$say($now['shares'], 'time', 'times')}, and {$say($now['savesAll'], 'person', 'people')} saved it.", $report->note === null ? null : "From your agent: {$report->note}", $report->advice === [] ? null : "What helps now: {$report->advice[0]}",
            ])),
            button: 'See the whole report', link: url("/sell/homes/{$home->id}"), stop: URL::signedRoute('sellers.stop', ['id' => $seller->id]),
            key: 'sellers.week',
        );
    }
}
