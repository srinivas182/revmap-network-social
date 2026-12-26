<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use App\Models\User;
use App\Modules\Listings\Contracts\AgencyListings;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Notifier;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Platform\Settings\Settings;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Someone with a stolen CRM login could take every home of an agency off the site, or put a wrong price on it.
 * So many such changes at once wait until the agency says that they are right.
 */
final readonly class Caution
{
    /** What the CRM says when a home goes on normally. */
    private const NORMAL = ['active', 'under_offer', 'sold', 'let', 'coming_soon', 'early_access'];

    public function __construct(private AgencyListings $homes, private AgencyDirectory $directory, private Notifier $notifier, private Settings $settings) {}

    /**
     * Looks at what waits, and holds it when it is too much.
     *
     * @param  Collection<int, Item>  $items
     * @return bool true when something was held
     */
    public function look(Connection $connection, Collection $items): bool
    {
        $live = null;

        foreach ($items->whereNull('is_risky') as $item) {
            $live ??= $this->homes->active($connection->agency_id, $connection->source());
            $item->update(['is_risky' => isset($live[$item->external_id]) && $this->isRisky($connection, $item)]);
        }

        $waiting = Item::query()->where(['connection_id' => $connection->id, 'status' => 'waiting', 'is_risky' => true]);
        $new = (clone $waiting)->distinct()->count('external_id');

        if ($new === 0) {
            return false;
        }

        $live ??= $this->homes->active($connection->agency_id, $connection->source());
        // One file for each home is common, so what went through in the last day counts too. What the agency agreed to does not.
        $done = Item::query()->where(['connection_id' => $connection->id, 'is_risky' => true])->whereIn('status', ['changed', 'new'])->where('done_at', '>', now()->subDay())->distinct()->count('external_id');
        $most = max((int) $this->settings->get('feeds.hold-homes'), (int) ceil((count($live) + $done) * (int) $this->settings->get('feeds.hold-part') / 100));

        if ($connection->held_at === null && $new + $done < $most) {
            return false;
        }

        $waiting->update(['status' => 'held']);
        $isFirst = $connection->held_at === null;
        $connection->update(['held_at' => $connection->held_at ?? now()]);
        $isFirst && $this->tell($connection, 'held', 'Your CRM wants to change many homes at once', 'We wait until you say that it is right. Your homes stay as they are.', 'Nothing is lost. Look at the list, and press Yes or No. If you did not change these homes yourself, press No and make a new FTP password.');

        return true;
    }

    /** @return int how many homes go on now, or stay as they are */
    public function decide(Connection $connection, bool $isRight): int
    {
        $held = Item::query()->where(['connection_id' => $connection->id, 'status' => 'held']);
        $total = (clone $held)->distinct()->count('external_id');
        // Agreed ones are not counted again, or the next normal change would be held as well.
        $held->update($isRight ? ['status' => 'waiting', 'is_risky' => false] : ['status' => 'refused', 'done_at' => now()]);
        $connection->update(['held_at' => null]);
        $isRight && RunLane::dispatch($connection->id);

        return $total;
    }

    /** @return list<array{address: string, what: string}> */
    public function held(Connection $connection): array
    {
        if ($connection->held_at === null) {
            return [];
        }

        $live = $this->homes->active($connection->agency_id, $connection->source());

        return array_values(Item::query()->where(['connection_id' => $connection->id, 'status' => 'held'])->orderByDesc('id')->limit(300)->get()->unique('external_id')->map(fn (Item $one): array => ['address' => $live[$one->external_id] ?? 'Home '.$one->external_id, 'what' => self::leaves($one) ? 'Off the market' : 'New price $'.number_format((int) ($one->payload['fields']['price'] ?? 0))])->all());
    }

    /** The FTP server tells us from where someone signed in. A place that we never saw is told to the agency. */
    public function came(Connection $connection, Request $request): void
    {
        $address = (string) $request->input('ip');

        if (filter_var($address, FILTER_VALIDATE_IP) === false) {
            return;
        }

        // The first part is the network of a company. The end changes all the time.
        $place = str_contains($address, ':') ? implode(':', array_slice(explode(':', (string) inet_ntop((string) inet_pton($address))), 0, 3)) : implode('.', array_slice(explode('.', $address), 0, 3));
        $isFirst = DB::table('feed_places')->where('connection_id', $connection->id)->doesntExist();
        $isNew = DB::table('feed_places')->insertOrIgnore(['connection_id' => $connection->id, 'place' => $place, 'first_at' => now(), 'last_at' => now()]) === 1;
        $isNew || DB::table('feed_places')->where(['connection_id' => $connection->id, 'place' => $place])->update(['last_at' => now()]);

        // Told once a day at most. Some CRMs send from many computers.
        if ($isNew && ! $isFirst && Cache::add("feeds.place.{$connection->id}", true, now()->addDay())) {
            $this->tell($connection, "place.{$place}", 'Your FTP login was used from a new place', 'If your CRM company moved, this is normal. If you are not sure, make a new FTP password now.', 'Making a new password takes one minute. Give it to your CRM company, and the old one stops at once.');
        }
    }

    private function isRisky(Connection $connection, Item $item): bool
    {
        if (self::leaves($item)) {
            return true;
        }

        $price = $item->payload['fields']['price'] ?? null;
        $before = is_numeric($price) ? Item::query()->where(['connection_id' => $connection->id, 'external_id' => $item->external_id])->whereIn('status', ['new', 'changed', 'same'])->latest('id')->first() : null;
        $was = $before?->payload['fields']['price'] ?? null;

        return is_numeric($price) && is_numeric($was) && $was > 0 && $price < $was / 2;
    }

    private static function leaves(Item $item): bool
    {
        $status = $item->payload['fields']['status'] ?? null;

        return is_string($status) && ! in_array($status, self::NORMAL, true);
    }

    private function tell(Connection $connection, string $key, string $title, string $words, string $more): void
    {
        foreach (User::query()->whereKey(array_unique(array_filter([$connection->user_id, $this->directory->owner($connection->agency_id)])))->get() as $user) {
            $this->notifier->tell($user, new Alert(AlertKind::Work, "crm.{$connection->id}.{$key}.".now()->toDateString(), $title, $words, '/crm', new Letter($title, $title, $user->firstName(), [$words, $more], button: 'Open my CRM', link: url('/crm'), key: 'feeds.caution')));
        }
    }
}
