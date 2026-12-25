<?php

declare(strict_types=1);

namespace App\Modules\Sharing;

use App\Models\User;
use App\Modules\Assistant\Contracts\AiDesk;
use App\Modules\Assistant\Contracts\Task;
use App\Modules\Groups\Contracts\GroupAccounts;
use App\Modules\Ledger\Contracts\Ledger;
use App\Modules\Listings\Contracts\PublicHome;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\Search\Contracts\HomeLists;
use App\Modules\Sharing\Contracts\ShareTrail;
use App\Platform\Features\Features;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Good homes to share, words and pictures for a post, and what it brought. */
final class EarnController
{
    private const RULES = 'You write one short post for a person in Australia who shares a home that someone else is selling, with friends and followers. Use only the facts given; never invent a feature, view, school, distance, price, return or legal claim. Never say that they own, sell or manage the home, or have been inside. Do not describe who should live there, do not say what it is worth, and never promise that anyone earns money. No hashtags, no link, at most one emoji. Plain, warm English. Output only the post. ';

    public const PLACES = ['facebook' => ['Facebook', 'At most 60 words in 2 short paragraphs. End with a friendly question.', 65], 'instagram' => ['Instagram', 'At most 40 words. The first line must make someone stop.', 45], 'text' => ['Message', 'At most 25 words, as to a friend.', 30]];

    public function __construct(private readonly PublicHomes $homes, private readonly AiDesk $desk, private readonly Links $links) {}

    public function index(#[CurrentUser] User $user, ShareTrail $trail, HomeLists $lists, Ledger $ledger, GroupAccounts $groups, Features $features): Response
    {
        $mine = $trail->numbers($user->id);
        $shared = $trail->homes($user->id, 60);
        $money = $features->enabled('wallet.on', $user) ? $ledger->of($user->id) : null;
        $link = $this->links->make($user, '/', 'Social Real Estate', 0, remember: false);

        return Inertia::render('sharing/earn', [
            'homes' => $lists->toShare([...$shared, ...$lists->saved($user->id)], $shared, 12), 'steps' => $mine['steps'], 'shared' => $mine['links'],
            'days' => array_map(fn (int $ago): array => ['at' => $day = today()->subDays($ago)->toDateString(), 'total' => $mine['days'][$day] ?? 0], range(27, 0)),
            'money' => $money === null ? null : ['ready' => $money['ready'], 'pending' => $money['pending'] + $money['check']], 'joined' => User::query()->where('introduced_by', $user->id)->count(),
            'link' => $link['link'], 'ad' => $link['ad'], 'groups' => array_map(fn (array $one): array => ['id' => $one['id'], 'name' => $one['name'], 'isManager' => $one['isManager'], 'isFirst' => $one['isFirst']], $groups->of($user)), 'earns' => $features->enabled('rewards.on', $user),
        ]);
    }

    /** Everything for one post. The words can be changed; the first line and the link cannot. */
    public function kit(#[CurrentUser] User $user, Request $request, int $id): JsonResponse
    {
        $home = $this->homes->find($id) ?? abort(404);
        $for = $request->validate(['for' => ['nullable', 'integer']])['for'] ?? null;
        $made = $this->links->make($user, "/property/{$home->card['slug']}", (string) $home->card['address'], $for === null ? null : (int) $for);
        $group = $made['for'];

        return response()->json([...$made, 'title' => $home->card['address'], 'texts' => array_map(fn (string $where): string => $this->plain($home, $where), array_combine($keys = array_keys(self::PLACES), $keys)),
            'pictures' => array_map(fn (string $shape): string => URL::temporarySignedRoute('share.picture', now()->addDay(), array_filter(['id' => $id, 'shape' => $shape, 'group' => $group, 'ad' => $made['ad'] === null ? null : 1])), array_combine($shapes = array_keys(Picture::SHAPES), $shapes)), 'ai' => $this->desk->offer($user, null)]);
    }

    public function write(#[CurrentUser] User $user, Request $request, int $id): JsonResponse
    {
        $home = $this->homes->find($id) ?? abort(404);
        $where = $request->validate(['where' => ['required', Rule::in(array_keys(self::PLACES))]])['where'];
        [, $how, $words] = self::PLACES[$where];
        $card = $home->card;
        $facts = implode("\n", array_filter([
            'Kind: '.strtolower($home->category).' '.['buy' => 'for sale', 'rent' => 'for rent', 'sold' => 'that was sold', 'let' => 'that was let'][$home->market], "Place: {$card['address']}", "Price: {$card['price']}", $home->beds === null ? null : "Bedrooms: {$home->beds}", $home->baths === null ? null : "Bathrooms: {$home->baths}", $home->cars === null ? null : "Car spaces: {$home->cars}",
            $home->features === [] ? null : 'Features: '.implode(', ', $home->features), $card['headline'] === null ? null : "Headline: {$card['headline']}",
        ]));
        $reply = $this->desk->ask($user, null, Task::PostDraft, self::RULES.$how, $facts, $words);

        return response()->json(['text' => trim($reply->text ?? $this->plain($home, $where)), 'byAi' => $reply->text !== null, 'left' => $reply->left, 'problem' => $reply->state === 'off' ? null : $reply->problem()]);
    }

    /** A signed address, so a phone can open and save the picture without signing in again. */
    public function picture(Request $request, Picture $picture, int $id): HttpResponse
    {
        $home = $this->homes->find($id) ?? abort(404);
        $shape = (string) $request->query('shape');
        abort_unless(array_key_exists($shape, Picture::SHAPES), 404);

        return response($picture->make($home->card, $shape, $request->boolean('ad')), 200, ['Content-Type' => 'image/jpeg', 'Content-Disposition' => "inline; filename=\"home-{$id}-{$shape}.jpg\"", 'Cache-Control' => 'private, max-age=3600']);
    }

    private function plain(PublicHome $home, string $where): string
    {
        $card = $home->card;
        $rooms = implode(', ', array_filter([$home->beds ? "{$home->beds} bed" : null, $home->baths ? "{$home->baths} bath" : null, $home->cars ? "{$home->cars} car" : null]));
        $what = ['buy' => 'for sale', 'rent' => 'for rent', 'sold' => 'sold', 'let' => 'let'][$home->market];

        return match ($where) {
            'text' => "I saw this home and thought of you: {$card['address']}, {$card['price']}.",
            'instagram' => ucfirst(trim("{$home->suburb}: {$rooms}", ': ')).".\n{$card['price']}. Who would like to see it?",
            default => "This home in {$home->suburb} is {$what}: {$card['address']}.\n\n".($rooms === '' ? '' : "{$rooms}. ")."{$card['price']}. Do you know someone who is looking?",
        };
    }
}
