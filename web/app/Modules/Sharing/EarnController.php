<?php

declare(strict_types=1);

namespace App\Modules\Sharing;

use App\Models\User;
use App\Modules\Assistant\Contracts\AiDesk;
use App\Modules\Assistant\Contracts\Task;
use App\Modules\Files\Contracts\FileStore;
use App\Modules\Groups\Contracts\GroupAccounts;
use App\Modules\Ledger\Contracts\Ledger;
use App\Modules\Listings\Contracts\HomeNews;
use App\Modules\Listings\Contracts\PublicHome;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\People\Contracts\Faces;
use App\Modules\Search\Contracts\HomeLists;
use App\Modules\Sharing\Contracts\ShareTrail;
use App\Modules\Sharing\Contracts\Studio;
use App\Modules\Social\Contracts\SocialPosts;
use App\Platform\Features\Features;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Good homes to share, words and pictures for a post, and what it brought. */
final class EarnController
{
    private const RULES = 'You write one short post for a person in Australia who shares a home that someone else is selling, with friends and followers. Use only the facts given; never invent a feature, view, school, distance, price, return or legal claim. Never say that they own, sell or manage the home, or have been inside. Do not describe who should live there, do not say what it is worth, and never promise that anyone earns money. No hashtags, no link, at most one emoji. Plain, warm English. Output only the post. ';

    /** Seven homes and one place to see more fill two rows. */
    private const FIRST = 7;

    public const PLACES = ['facebook' => ['Facebook', 'At most 60 words in 2 short paragraphs. End with a friendly question.', 65], 'instagram' => ['Instagram', 'At most 40 words. The first line must make someone stop.', 45], 'text' => ['Message', 'At most 25 words, as to a friend.', 30]];

    public function __construct(private readonly PublicHomes $homes, private readonly AiDesk $desk, private readonly Links $links, private readonly Today $today, private readonly CurrentRole $current, private readonly SocialPosts $social) {}

    /** What sharing brought, and one next step. */
    public function overview(#[CurrentUser] User $user, Request $request, ShareTrail $trail, HomeLists $lists, Ledger $ledger, GroupAccounts $groups, Features $features, Results $results, Faces $faces): Response|RedirectResponse
    {
        // Older links open one home here. The homes have their own page now.
        if ($request->integer('home') > 0) {
            return redirect('/share/homes?home='.$request->integer('home'));
        }

        $mine = $trail->numbers($user->id);
        $shared = $trail->homes($user->id, 60);
        $like = [...$shared, ...$lists->saved($user->id)];
        $money = $features->enabled('wallet.on', $user) ? $ledger->of($user->id) : null;
        $link = $this->links->make($user, '/join', 'Join Social Real Estate', 0, remember: false);
        $brought = User::query()->where('introduced_by', $user->id);
        $new = (clone $brought)->latest()->latest('id')->limit(5)->pluck('created_at', 'id');
        $newest = array_values($new->keys()->map(fn (mixed $id): int => (int) $id)->all());
        $people = $faces->of($newest);
        $today = $features->enabled('sharing.today', $user) ? $this->today->for($user, array_slice($like, 0, 60)) : [];
        // Four homes to share now, also for someone who never shared: first the ones with news, then others.
        $next = array_slice($today, 0, 4);
        $taken = array_map(fn (array $one): int => $one['home']['id'], $next);
        foreach ($lists->toShare($like, [...$shared, ...$taken], 4) as $home) {
            if (count($next) < 4 && ! in_array($home['id'], $taken, true)) {
                $next[] = ['kind' => 'new', 'tag' => null, 'words' => null, 'home' => $home];
            }
        }
        $rows = array_values(array_filter($results->of($user)['rows'], fn (array $one): bool => $one['people'] > 0 && $one['link'] !== null));
        usort($rows, fn (array $a, array $b): int => $b['people'] <=> $a['people']);

        return Inertia::render('sharing/overview', [
            'steps' => $mine['steps'], 'hasShared' => $shared !== [], 'links' => $mine['links'], 'days' => array_map(fn (int $ago): array => ['at' => $day = today()->subDays($ago)->toDateString(), 'total' => $mine['days'][$day] ?? 0], range(27, 0)),
            'money' => $money === null ? null : ['ready' => $money['ready'], 'pending' => $money['pending'] + $money['check']], 'joined' => (clone $brought)->count(), 'joinedLately' => (clone $brought)->where('created_at', '>', now()->subDays(28))->count(),
            'link' => $link['link'], 'ad' => $link['ad'], 'earns' => $features->enabled('rewards.on', $user), 'groups' => array_map(fn (array $one): array => ['id' => $one['id'], 'name' => $one['name'], 'isManager' => $one['isManager'], 'isFirst' => $one['isFirst']], $groups->of($user)),
            'places' => $results->places($user), 'best' => array_map(fn (array $one): array => ['title' => $one['title'], 'path' => $one['path'], 'people' => $one['people'], 'joined' => $one['joined'], 'asked' => $one['steps']['asked'], 'worked' => $one['worked']], array_slice($rows, 0, 5)),
            'people' => array_values(array_map(fn (int $id): array => ['id' => $id, ...$people[$id], 'at' => CarbonImmutable::parse((string) $new[$id])->toIso8601String()], array_filter($newest, fn (int $id): bool => isset($people[$id])))),
            'next' => $next,
        ]);
    }

    public function index(#[CurrentUser] User $user, ShareTrail $trail, HomeLists $lists, Ledger $ledger, GroupAccounts $groups, Features $features): Response
    {
        $own = $this->own($user);
        $mine = $trail->numbers($user->id);
        $shared = $trail->homes($user->id, 60);
        $money = $features->enabled('wallet.on', $user) ? $ledger->of($user->id) : null;
        $link = $this->links->make($user, '/join', 'Join Social Real Estate', 0, remember: false);
        $like = [...$shared, ...$lists->saved($user->id)];

        return Inertia::render('sharing/earn', [
            'homes' => $lists->toShare($like, $shared, 12), 'mine' => $own === null ? null : $lists->pick('', ...$own, skip: 0, most: self::FIRST), 'fresh' => $lists->pick('', $own['agentId'] ?? null, $own['agencyId'] ?? null, 0, self::FIRST, isOthers: true), 'today' => $features->enabled('sharing.today', $user) ? $this->today->for($user, array_slice($like, 0, 60)) : [], 'steps' => $mine['steps'], 'shared' => $mine['links'],
            'days' => array_map(fn (int $ago): array => ['at' => $day = today()->subDays($ago)->toDateString(), 'total' => $mine['days'][$day] ?? 0], range(27, 0)),
            'money' => $money === null ? null : ['ready' => $money['ready'], 'pending' => $money['pending'] + $money['check']], 'joined' => User::query()->where('introduced_by', $user->id)->count(),
            'link' => $link['link'], 'ad' => $link['ad'], 'groups' => array_map(fn (array $one): array => ['id' => $one['id'], 'name' => $one['name'], 'isManager' => $one['isManager'], 'isFirst' => $one['isFirst']], $groups->of($user)), 'earns' => $features->enabled('rewards.on', $user),
        ]);
    }

    /** The next homes, or the ones that fit the words. */
    public function find(#[CurrentUser] User $user, Request $request, HomeLists $lists): JsonResponse
    {
        $input = $request->validate(['q' => ['nullable', 'string', 'max:80'], 'mine' => ['nullable', 'boolean'], 'others' => ['nullable', 'boolean'], 'after' => ['nullable', 'integer', 'min:0', 'max:2000']]);
        $nobody = ['agentId' => null, 'agencyId' => null];
        $own = $request->boolean('mine') ? ($this->own($user) ?? abort(404)) : ($request->boolean('others') ? ($this->own($user) ?? $nobody) : $nobody);

        return response()->json($lists->pick((string) ($input['q'] ?? ''), ...$own, skip: (int) ($input['after'] ?? 0), most: 12, isOthers: $request->boolean('others')));
    }

    /**
     * Who lists homes sees those first: the whole agency for its owner and office, their own for an agent.
     *
     * @return array{agentId: int|null, agencyId: int|null}|null
     */
    private function own(User $user): ?array
    {
        $role = $this->current->get();

        return match ($role?->role) {
            Role::Agency, Role::Staff => $role->agencyId === null ? null : ['agentId' => null, 'agencyId' => $role->agencyId],
            Role::Agent, Role::PropertyManager => ['agentId' => $user->id, 'agencyId' => null],
            default => null,
        };
    }

    /** Everything for one post. The words can be changed; the first line and the link cannot. */
    public function kit(#[CurrentUser] User $user, Request $request, Features $features, int $id): JsonResponse
    {
        $home = $this->homes->find($id) ?? abort(404);
        $input = $request->validate(['for' => ['nullable', 'integer'], 'why' => ['nullable', Rule::in(HomeNews::KINDS)]]);
        $for = $input['for'] ?? null;
        $made = $this->links->make($user, "/property/{$home->card['slug']}", (string) $home->card['address'], $for === null ? null : (int) $for);
        $group = $made['for'];
        // The reason is on the picture only while it is true.
        [$post, $words] = $this->today->post($home, $input['why'] ?? null, $made['ad'] !== null);
        $why = $words === null ? null : ($input['why'] ?? null);

        return response()->json([...$made, 'social' => $this->social->accounts($user), 'card' => $why, 'title' => $home->card['address'], 'tag' => $post->tag, 'reel' => $features->enabled('sharing.reels', $user) && $post->photos !== [], 'texts' => array_map(fn (string $where): string => $this->plain($home, $where, $why, $words), array_combine($keys = array_keys(self::PLACES), $keys)), 'posts' => $this->posts($home, $why, $words, $made['ad'], $user->name),
            'pictures' => array_map(fn (string $shape): string => URL::temporarySignedRoute('share.picture', now()->addDay(), array_filter(['id' => $id, 'shape' => $shape, 'group' => $group, 'why' => $why, 'ad' => $made['ad'] === null ? null : 1])), array_combine($shapes = array_keys(Picture::SHAPES), $shapes)), 'ai' => $this->desk->offer($user, null)]);
    }

    /** One press on a sign: the link is made, and the place opens with the home in it. */
    public function to(#[CurrentUser] User $user, Request $request, int $id, string $place): RedirectResponse
    {
        $home = $this->homes->find($id) ?? abort(404);
        $why = $request->validate(['why' => ['nullable', Rule::in(HomeNews::KINDS)]])['why'] ?? null;
        $made = $this->links->make($user, "/property/{$home->card['slug']}", (string) $home->card['address'], null);
        [, $words] = $this->today->post($home, $why, $made['ad'] !== null);
        $why = $words === null ? null : $why;

        return redirect()->away(Networks::address($place, Networks::link($made['link'], $place, $why), $this->posts($home, $why, $words, $made['ad'], $user->name)));
    }

    /** Posts it now to the accounts that this member connected and chose. */
    public function now(#[CurrentUser] User $user, Request $request, int $id): JsonResponse
    {
        $home = $this->homes->find($id) ?? abort(404);
        $input = $request->validate([...self::NOW, 'why' => ['nullable', Rule::in(HomeNews::KINDS)]], self::NOW_WORDS);
        $made = $this->links->make($user, "/property/{$home->card['slug']}", (string) $home->card['address'], isset($input['for']) ? (int) $input['for'] : null);
        [, $words] = $this->today->post($home, $input['why'] ?? null, $made['ad'] !== null);
        $why = $words === null ? null : ($input['why'] ?? null);
        $picture = URL::temporarySignedRoute('share.picture', now()->addDay(), array_filter(['id' => $id, 'shape' => 'square', 'group' => $made['for'], 'why' => $why, 'ad' => $made['ad'] === null ? null : 1]));

        return response()->json($this->social->post($user, array_values(array_map(intval(...), $input['accounts'])), self::words($this->posts($home, $why, $words, $made['ad'], $user->name), $input['own'] ?? null, $made['ad']), fn (string $place): string => Networks::link($made['link'], $place, $why), (string) $home->card['address'], $picture, $input['key']));
    }

    public const NOW = ['accounts' => ['required', 'array', 'min:1', 'max:20'], 'accounts.*' => ['integer'], 'own' => ['nullable', 'string', 'max:2000'], 'for' => ['nullable', 'integer'], 'key' => ['required', 'string', 'max:60', 'regex:/^[A-Za-z0-9-]+$/']];

    public const NOW_WORDS = ['accounts.required' => 'Choose where it goes.'];

    /**
     * Someone's own words take the place of ours. The mark that the law asks for stays.
     *
     * @param  array<string, string>  $posts
     * @return array<string, string>
     */
    public static function words(array $posts, ?string $own, ?string $ad): array
    {
        return $own === null || trim($own) === '' ? $posts : array_fill_keys(['facebook', 'instagram', 'linkedin'], ReadyPost::say($ad, trim($own)."\n\n{link}"));
    }

    /** Asks for the film, and later asks again if it is there. */
    public function reel(#[CurrentUser] User $user, Request $request, Studio $studio, int $id): JsonResponse
    {
        $home = $this->homes->find($id) ?? abort(404);
        $input = $request->validate(['for' => ['nullable', 'integer'], 'why' => ['nullable', Rule::in(HomeNews::KINDS)]]);
        $made = $this->links->make($user, "/property/{$home->card['slug']}", (string) $home->card['address'], isset($input['for']) ? (int) $input['for'] : null, remember: false);
        [$post] = $this->today->post($home, $input['why'] ?? null, $made['ad'] !== null);
        abort_if($post->photos === [], 404);

        return response()->json($studio->reel($user, $post, $made['link']));
    }

    /** A signed address, for the same reason as a picture. A phone asks for a film in parts, so parts are given. */
    public function film(FileStore $files, string $token): BinaryFileResponse
    {
        $row = DB::table('share_reels')->where(['token' => $token, 'state' => 'ready'])->first(['place', 'path']) ?? abort(404);
        // A copy for this answer only.
        $copy = (string) tempnam(sys_get_temp_dir(), 'reel');
        file_put_contents($copy, $files->get((string) $row->place, (string) $row->path) ?? abort(404));

        return response()->file($copy, ['Content-Type' => 'video/mp4', 'Content-Disposition' => 'inline; filename="social-real-estate.mp4"', 'Cache-Control' => 'private, max-age=3600'])->deleteFileAfterSend();
    }

    public function write(#[CurrentUser] User $user, Request $request, int $id): JsonResponse
    {
        $home = $this->homes->find($id) ?? abort(404);
        $where = $request->validate(['where' => ['required', Rule::in(array_keys(self::PLACES))]])['where'];
        [, $how, $words] = self::PLACES[$where];
        $card = $home->card;
        $facts = implode("\n", array_filter([
            'Kind: '.strtolower($home->category).' '.['buy' => 'for sale', 'rent' => 'for rent', 'sold' => 'that was sold', 'let' => 'that was let'][$home->market], "Place: {$this->today->address($home)}", "Price: {$card['price']}", $home->beds === null ? null : "Bedrooms: {$home->beds}", $home->baths === null ? null : "Bathrooms: {$home->baths}", $home->cars === null ? null : "Car spaces: {$home->cars}",
            $home->features === [] ? null : 'Features: '.implode(', ', $home->features), $card['headline'] === null ? null : "Headline: {$card['headline']}",
            ($seen = array_slice(array_filter(array_column($this->homes->page($id)['media'] ?? [], 'caption')), 0, 8)) === [] ? null : 'What the agent wrote under the photos: '.implode(' ', $seen),
        ]));
        $reply = $this->desk->ask($user, null, Task::PostDraft, self::RULES.$how, $facts, $words);

        return response()->json(['text' => trim($reply->text ?? $this->plain($home, $where)), 'byAi' => $reply->text !== null, 'left' => $reply->left, 'problem' => $reply->state === 'off' ? null : $reply->problem()]);
    }

    /** A signed address, so a phone can open and save the picture without signing in again. */
    public function picture(Request $request, Studio $studio, int $id): HttpResponse
    {
        $home = $this->homes->find($id) ?? abort(404);
        $shape = (string) $request->query('shape');
        abort_unless(array_key_exists($shape, Picture::SHAPES), 404);

        $why = $request->query('why');
        [$post] = $this->today->post($home, is_string($why) ? $why : null, $request->boolean('ad'));

        return response($studio->picture($post, $shape), 200, ['Content-Type' => 'image/jpeg', 'Content-Disposition' => "inline; filename=\"home-{$id}-{$shape}.jpg\"", 'Cache-Control' => 'private, max-age=3600']);
    }

    /** @return array<string, string> the home in the words of each place, from its facts only */
    private function posts(PublicHome $home, ?string $why, ?string $words, ?string $ad, string $name): array
    {
        $card = $home->card;
        $place = $this->today->address($home);
        $isGone = in_array($home->market, ['sold', 'let'], true);
        $rooms = implode(', ', array_filter([$home->beds ? "{$home->beds} bed" : null, $home->baths ? "{$home->baths} bath" : null, $home->cars ? "{$home->cars} car" : null]));
        $what = $rooms === '' ? 'A home' : $rooms;
        // The price of a sold home is not always public, so the words never tell it.
        $hook = match (true) {
            $why === 'new' => "This just came up in {$home->suburb}: {$what}.\nSomeone here knows the right person for it.",
            $why === 'open' => "{$words}, in {$home->suburb}.\nWho is coming to have a look?",
            $why === 'price' => "The price of this one in {$home->suburb} just changed.\nHave a look at what it is now.",
            $why === 'auction' => "{$words}, in {$home->suburb}.\nWhat do you think it will go for?",
            $isGone => "This one in {$home->suburb} is gone.\nIt makes you wonder about your own street, doesn’t it?",
            $home->market === 'rent' => "Somebody here is looking for a place in {$home->suburb}, right?\n{$what}. Have a look before it is gone.",
            default => "{$what} in {$home->suburb}.\nLook through the photos and tell me: would you live here?",
        };
        $first = $words !== null ? ($why === 'new' ? 'New on the market' : $words) : ['buy' => 'For sale', 'rent' => 'For rent', 'sold' => 'Sold', 'let' => 'Leased'][$home->market];
        $tag = (string) preg_replace('/[^A-Za-z]/', '', ucwords($home->suburb));

        return ReadyPost::make("{$first}: {$place}", $hook, (string) ($card['headline'] ?? "A home in {$home->suburb}."), $isGone ? 'Do you know someone who thinks about selling?' : 'Do you know someone who is looking?',
            array_values(array_filter([$rooms === '' ? null : $rooms, (string) $card['price'], ...array_slice($home->features, 0, 3)])), array_values(array_filter([$tag === '' ? null : $tag, $tag === '' ? null : "{$tag}RealEstate", ['buy' => 'ForSale', 'rent' => 'ForRent', 'sold' => 'JustSold', 'let' => 'JustLeased'][$home->market], 'AustralianProperty', 'HouseHunting'])), $ad, $name);
    }

    private function plain(PublicHome $home, string $where, ?string $why = null, ?string $words = null): string
    {
        $card = $home->card;
        $address = $this->today->address($home);
        $rooms = implode(', ', array_filter([$home->beds ? "{$home->beds} bed" : null, $home->baths ? "{$home->baths} bath" : null, $home->cars ? "{$home->cars} car" : null]));
        $what = ['buy' => 'for sale', 'rent' => 'for rent', 'sold' => 'sold', 'let' => 'let'][$home->market];

        if ($why !== null && $words !== null) {
            $first = ['new' => 'New on the market', 'open' => $words, 'price' => 'New price', 'auction' => $words, 'sold' => 'Just sold', 'let' => 'Just leased'][$why] ?? $words;
            $ask = in_array($why, ['sold', 'let'], true) ? 'Do you know someone who thinks about selling?' : 'Do you know someone who is looking?';

            return match ($where) {
                'text' => "{$first}: {$address}, {$card['price']}.",
                'instagram' => "{$first}.\n{$home->suburb}".($rooms === '' ? '' : ": {$rooms}").". {$card['price']}.",
                default => "{$first}: {$address}.\n\n".($rooms === '' ? '' : "{$rooms}. ")."{$card['price']}. {$ask}",
            };
        }

        return match ($where) {
            'text' => "I saw this home and thought of you: {$address}, {$card['price']}.",
            'instagram' => ucfirst(trim("{$home->suburb}: {$rooms}", ': ')).".\n{$card['price']}. Who would like to see it?",
            default => "This home in {$home->suburb} is {$what}: {$address}.\n\n".($rooms === '' ? '' : "{$rooms}. ")."{$card['price']}. Do you know someone who is looking?",
        };
    }
}
