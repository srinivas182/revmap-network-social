<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use App\Modules\Search\Contracts\HomeLists;
use App\Platform\Speed\Measure;
use App\Platform\Speed\ProvidesSpeed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** 1,000 agencies send changes in the same minute. It needs the feeds worker to run, as on the real server. */
final readonly class FeedsSpeed implements ProvidesSpeed
{
    private const AGENCIES = 1000;

    private const CHANGES = 5;

    private const WAIT = 1800;

    public function __construct(private Inbox $inbox, private HomeLists $lists) {}

    public function measure(): array
    {
        $agencies = DB::table('agencies')->orderBy('id')->limit(self::AGENCIES)->pluck('id');
        $town = DB::table('place_suburbs')->orderBy('id')->first(['name', 'state', 'postcode']);

        if ($town === null) {
            return [];
        }

        $run = Str::lower(Str::random(6));
        $start = now();

        foreach ($agencies as $at => $id) {
            $connection = Connection::query()->firstOrCreate(['agency_id' => $id, 'code' => "LOAD{$id}"], ['crm' => 'eagle', 'token_hash' => hash('sha256', Str::random(48))]);
            $homes = implode('', array_map(fn (int $n): string => "<residential modTime=\"{$start->format('Y-m-d-H:i:s')}\" status=\"current\"><agentID>LOAD{$id}</agentID><uniqueID>{$run}-{$n}</uniqueID><authority value=\"exclusive\"/><price display=\"yes\">".(500_000 + $at * 100 + $n)."</price><address display=\"yes\"><streetNumber>{$n}</streetNumber><street>Load Street</street><suburb>{$town->name}</suburb><state>{$town->state}</state><postcode>{$town->postcode}</postcode></address><category name=\"House\"/><headline>Invented home</headline><description>An invented home for a load test.</description><features><bedrooms>3</bedrooms><bathrooms>1</bathrooms></features></residential>", range(1, self::CHANGES)));
            $this->inbox->take("<propertyList>{$homes}</propertyList>", 'https', null, $connection);
        }

        $sent = Message::query()->where('created_at', '>=', $start->startOfSecond())->pluck('id');
        $until = time() + self::WAIT;

        while (time() < $until && Item::query()->whereIn('message_id', $sent)->whereIn('status', ['new', 'changed'])->count() < count($sent) * self::CHANGES) {
            sleep(1);
        }

        // Live means that people find it, so the search must have it too.
        $made = array_values(array_map(intval(...), Item::query()->whereIn('message_id', $sent)->whereIn('status', ['new', 'changed'])->pluck('listing_id')->all()));

        while (time() < $until && count($this->lists->some(array_slice($made, -200))) < min(200, count($made))) {
            sleep(1);
        }

        $all = (int) ceil($start->diffInSeconds(now()));
        $waits = Item::query()->toBase()->join('feed_messages', 'feed_messages.id', '=', 'message_id')->whereIn('message_id', $sent)->whereIn('feed_items.status', ['new', 'changed'])
            ->selectRaw('count(*) as done, percentile_cont(0.5) within group (order by extract(epoch from done_at - feed_messages.created_at)) as usual')->first();
        $done = (int) ($waits->done ?? 0);
        $note = number_format($done).' of '.number_format(count($sent) * self::CHANGES).' changes from '.number_format(count($sent)).' agencies were live';

        return [
            new Measure('Change from a CRM is live, middle one', round((float) ($waits->usual ?? self::WAIT), 1), round((float) ($waits->usual ?? self::WAIT), 1), 120, 's', $note),
            new Measure('Change from a CRM is live, last one', (float) $all, $done < count($sent) * self::CHANGES ? (float) self::WAIT : (float) $all, 120, 's', 'From the first file sent until the last home could be found'),
        ];
    }
}
