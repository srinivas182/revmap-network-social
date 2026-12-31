<?php

declare(strict_types=1);

namespace App\Modules\Moments;

use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\Moments\Contracts\SoldAddress;
use App\Modules\People\Contracts\PublicPeople;
use App\Modules\Search\Contracts\HomeLists;
use App\Modules\Sellers\Contracts\HomeOwners;
use App\Modules\Sharing\Contracts\Post;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** The words, the picture and the page of one moment. The price only when it is public, the address only when the seller agrees. */
final readonly class Cards implements SoldAddress
{
    public function __construct(private PublicHomes $homes, private HomeOwners $owners, private PublicPeople $people, private HomeLists $lists) {}

    /**
     * @return array{title: string, words: string, path: string, name: string, post: Post, texts: array{facebook: string, instagram: string, text: string}, address: array{may: bool|null, asks: string|null}|null}|null null when there is nothing to show any more
     */
    public function of(Moment $one, bool $isAd = false): ?array
    {
        return match ($one->kind) {
            Kind::Goal => $this->goal($one, $isAd), Kind::Month => $this->month($one, $isAd), default => $this->home($one, $isAd),
        };
    }

    /** @return array{title: string, words: string, path: string, name: string, post: Post, texts: array{facebook: string, instagram: string, text: string}, address: array{may: bool|null, asks: string|null}|null}|null */
    private function home(Moment $one, bool $isAd): ?array
    {
        $home = $one->listing_id === null ? null : $this->homes->find($one->listing_id);

        if ($home === null) {
            return null;
        }

        $kind = $one->kind;
        $card = $home->card;
        $may = $kind->isEnd() ? $this->mayAddress($home->id) : null;
        $where = $kind->isEnd() && $may !== true ? "{$home->suburb} {$home->state}" : (string) $card['address'];
        $price = $kind->isEnd() ? ($home->market === 'sold' && $home->price !== null ? 'Sold for $'.number_format($home->price) : ($home->market === 'let' ? 'Leased' : 'Sold')) : (string) $card['price'];
        $rooms = implode(', ', array_filter([$home->beds ? "{$home->beds} bed" : null, $home->baths ? "{$home->baths} bath" : null, $home->cars ? "{$home->cars} car" : null]));
        $suburb = $home->suburb;
        $saves = number_format((int) ($one->data['saves'] ?? 0));
        $isSeller = $one->part === 'seller';
        $visit = $home->nextVisit === null ? null : 'Open '.CarbonImmutable::parse($home->nextVisit)->setTimezone($this->zone($home->state))->format('l g:i a');

        // The agent reads the time. The post, which everyone can see, sends people to the page.
        $told = app(Settings::class)->get('inspections.sign-in') ? null : $visit;
        $for = $home->market === 'sold' && $home->price !== null ? ' for $'.number_format($home->price) : '';

        [$title, $words, $head, $long, $short] = match ($kind) {
            Kind::Sold => $isSeller ? ['Your home is sold', 'Well done. That is a big day.', $price, "Our home in {$where} is sold. Thank you to everyone who helped, came to see it and shared it.", "Sold! Our home in {$where} has a new owner."] : ['You sold a home', "{$where}. Well done.", $price, "Just sold in {$where}{$for}. Congratulations to the sellers and to the new owners.\n\nAre you thinking about selling? Ask me.", "Just sold in {$where}{$for}. Are you next?"],
            Kind::Leased => $isSeller ? ['Your home is leased', 'Well done.', 'Leased', "Our home in {$where} is leased. Thank you to everyone who came to see it.", "Leased! Our home in {$where}."] : ['You leased a home', "{$where}. Well done.", 'Leased', "Just leased in {$where}. Welcome to the new people.\n\nDo you have a home to lease? Ask me.", "Just leased in {$where}."],
            Kind::Bought => ['You found your home', 'Congratulations, and welcome home.', 'We found our home', "We found our new home in {$suburb}. Thank you to everyone who helped us look.", "We found our new home in {$suburb}!"],
            Kind::Brought => ['Your share brought the buyer', 'Someone opened your link, and that home is now theirs.', 'Found a new owner', "I shared this home in {$suburb}, and it found its new owner. Who is looking next?", "I shared this home in {$suburb}, and it found its new owner."],
            Kind::Listed => [$isSeller ? 'Your home is live' : 'Your listing is live', 'Everyone can see it now. The first days bring the most people.', $price, ($isSeller ? 'Our home is' : 'Just listed:')." {$where}.\n\n".($rooms === '' ? '' : "{$rooms}. ")."{$price}. Do you know someone who is looking?", "Just listed: {$where}, {$price}."],
            Kind::Open => ['First open home today', $visit === null ? 'Good luck today.' : "{$visit}. Good luck.", $price, "Our first open home is today: {$where}.".($told === null ? "\n\nSee the time on the page of the home." : "\n\n{$told}. Come and have a look."), "First open home today: {$where}."],
            Kind::Auction => ['Auction today', 'Good luck today.', 'Auction today', "Auction today: {$where}. Come and watch, or tell someone who is looking.", "Auction today: {$where}."],
            default => ["{$saves} people saved ".($isSeller ? 'your home' : 'this home'), 'That is a good moment to share it again.', $price, "{$saves} people saved this home: {$where}.\n\n".($rooms === '' ? '' : "{$rooms}. ")."{$price}. Have you seen it?", "{$saves} people saved this home: {$where}."],
        };

        return [
            'title' => $title, 'words' => $words, 'path' => "/property/{$card['slug']}", 'name' => $kind->isEnd() ? "{$price}, {$where}" : $where,
            'post' => new Post(array_values($card['photos']), $head, $where, array_values(array_filter([$rooms === '' ? null : $rooms, $kind === Kind::Open ? $told : null, $kind === Kind::Saves ? "{$saves} people saved it" : null])), $kind->tag(), $isAd, $kind->tune()),
            'texts' => ['facebook' => $long, 'instagram' => $short, 'text' => $short],
            'address' => $kind->isEnd() ? ['may' => $may, 'asks' => $this->mayAsk($one) ? $one->part : null] : null,
        ];
    }

    /** @return array{title: string, words: string, path: string, name: string, post: Post, texts: array{facebook: string, instagram: string, text: string}, address: null} */
    private function goal(Moment $one, bool $isAd): array
    {
        $name = (string) ($one->data['name'] ?? '');
        $goal = '$'.number_format(intdiv((int) ($one->data['goal'] ?? 0), 100));
        $picture = $one->data['picture'] ?? null;

        return [
            'title' => "{$name} reached its goal", 'words' => "{$goal} raised. Thank the people who helped.", 'path' => '/groups/'.($one->data['slug'] ?? ''), 'name' => "{$name} reached its goal", 'post' => new Post([is_string($picture) ? $picture : ''], "{$goal} raised", $name, ['Thank you to everyone who helped'], $one->kind->tag(), $isAd, $one->kind->tune()),
            'texts' => ['facebook' => "We did it. {$name} raised {$goal}, because people shared homes.\n\nThank you to everyone who helped.", 'instagram' => "{$goal} raised for {$name}. Thank you!", 'text' => "{$name} reached its goal of {$goal}. Thank you for helping."], 'address' => null,
        ];
    }

    /** @return array{title: string, words: string, path: string, name: string, post: Post, texts: array{facebook: string, instagram: string, text: string}, address: null} */
    private function month(Moment $one, bool $isAd): array
    {
        $number = fn (string $key, string $word): ?string => ($count = (int) ($one->data[$key] ?? 0)) === 0 ? null : "{$count} {$word}";
        $parts = array_values(array_filter([$number('sold', 'sold'), $number('let', 'leased'), $number('listed', 'new on the market')]));
        $month = (string) ($one->data['month'] ?? '');
        $agent = $this->people->agents([$one->user_id])[$one->user_id] ?? null;
        $photos = [];

        foreach ($this->lists->some(array_values(array_map(intval(...), (array) ($one->data['homes'] ?? [])))) as $card) {
            is_string($first = $card['photos'][0] ?? null) && $photos[] = $first;
        }

        return [
            'title' => "Your {$month}", 'words' => implode(', ', $parts).'.', 'path' => $agent === null ? '/' : "/agent/{$agent['slug']}", 'name' => "My {$month}", 'post' => new Post($photos === [] ? [''] : $photos, $parts[0] ?? $month, "{$month}".($agent === null ? '' : ", {$agent['name']}"), array_slice($parts, 1), $one->kind->tag(), $isAd, $one->kind->tune()),
            'texts' => ['facebook' => "My {$month}: ".implode(', ', $parts).".\n\nThank you to everyone who trusted me with their home.", 'instagram' => "{$month}: ".implode(', ', $parts).'. Thank you!', 'text' => "My {$month}: ".implode(', ', $parts).'.'], 'address' => null,
        ];
    }

    public function mayAddress(int $home): ?bool
    {
        $said = DB::table('moment_homes')->where('listing_id', $home)->first(['may_address', 'said_as']);

        // Once a seller is here, only the seller's own word counts.
        return $said === null || ($said->said_as !== 'seller' && $this->owners->of($home) !== []) ? null : (bool) $said->may_address;
    }

    /** The seller says it. When no seller is on SRE, the agent asks them and writes the answer. */
    public function mayAsk(Moment $one): bool
    {
        return $one->kind->isEnd() && $one->listing_id !== null && ($one->part === 'seller' || ($one->part === 'agent' && $this->owners->of($one->listing_id) === []));
    }

    private function zone(string $state): string
    {
        return ['QLD' => 'Australia/Brisbane', 'WA' => 'Australia/Perth', 'SA' => 'Australia/Adelaide', 'NT' => 'Australia/Darwin'][$state] ?? 'Australia/Melbourne';
    }
}
