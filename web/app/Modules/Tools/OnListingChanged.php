<?php

declare(strict_types=1);

namespace App\Modules\Tools;

use App\Models\User;
use App\Modules\Listings\Contracts\HomeNews;
use App\Modules\Listings\Contracts\PublicHome;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\Listings\Contracts\TypedAddress;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Notifier;
use App\Modules\Search\Contracts\SharedFolders;
use App\Platform\Events\RecordedEvent;
use App\Platform\Features\Features;
use Illuminate\Support\Facades\DB;

/** A home that somebody rated changes: they hear of it, unless they said it is not for them. */
final readonly class OnListingChanged
{
    private const OVER = ['under_offer' => 'is under offer', 'sold' => 'is sold', 'let' => 'has a tenant'];

    public function __construct(private PublicHomes $homes, private HomeNews $news, private SharedFolders $folders, private Notifier $notifier, private Features $features) {}

    public function handle(RecordedEvent $event): void
    {
        $id = (int) $event->payload['listing_id'];
        $fields = (array) $event->payload['fields'];
        $status = (string) $event->payload['status'];

        if (! $this->features->enabled('tools.checks') || array_intersect($fields, ['status', 'price', 'rent_week', 'street', 'street_number', 'unit', 'show_address']) === []) {
            return;
        }

        $home = $this->homes->find($id);

        if ($home === null) {
            return;
        }

        in_array($home->market, ['buy', 'rent'], true) && $this->welcome($home);
        $address = (string) $home->card['address'];

        if (in_array('status', $fields, true) && isset(self::OVER[$status])) {
            $this->tell($id, "seen.{$id}.{$status}", "{$address} ".self::OVER[$status], 'You rated this home. Your marks stay, so you can compare the next one with it.');
        } elseif (array_intersect($fields, ['price', 'rent_week']) !== [] && $this->news->cheaperSince($id)?->isAfter(now()->subDay())) {
            $this->tell($id, "seen.{$id}.price.".now()->toDateString(), 'The price of a home you rated went down', "{$address}: {$home->card['price']}.");
        }
    }

    /** People who looked at this home before it was on SRE keep their marks, and the home gets its photos and facts. */
    private function welcome(PublicHome $home): void
    {
        if ($home->number === null || $home->street === null) {
            return;
        }

        $plain = mb_substr(TypedAddress::plain(($home->unit ? "{$home->unit}/" : '')."{$home->number} {$home->street}, {$home->suburb} {$home->state} {$home->postcode}")." {$home->state}", 0, 190);

        foreach (SeenHome::query()->with('user')->whereNull('listing_id')->where('plain', $plain)->limit(500)->get() as $seen) {
            DB::transaction(function () use ($seen, $home): void {
                $known = HomeCheck::query()->where('listing_id', $home->id)->pluck('user_id')->all();
                // Somebody who rated both keeps the marks of the home on SRE.
                $seen->checks()->whereNotIn('user_id', $known)->update(['listing_id' => $home->id, 'seen_id' => null]);
                $seen->update(['listing_id' => $home->id]);
                $seen->folder_id === null ? $this->folders->keep($seen->user, $home->id) : $this->folders->put($seen->user, $seen->folder_id, $home->id);
            });
            $this->notifier->tell($seen->user, new Alert(AlertKind::Seen, "seen.here.{$home->id}", 'A home you looked at is on SRE now', "{$home->card['address']}. Your marks are there already.", "/home-check/{$home->id}"));
        }
    }

    private function tell(int $id, string $key, string $title, string $words): void
    {
        User::query()->whereIn('id', HomeCheck::query()->where('listing_id', $id)->where(fn ($any) => $any->whereNull('verdict')->orWhere('verdict', '<>', 'no'))->where('items', '<>', '{}')->select('user_id'))
            ->chunkById(200, fn ($people) => $people->each(fn (User $user) => $this->notifier->tell($user, new Alert(AlertKind::Seen, $key, $title, $words, "/home-check/{$id}"))));
    }
}
