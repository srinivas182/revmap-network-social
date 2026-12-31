<?php

declare(strict_types=1);

namespace App\Modules\Sharing;

use App\Models\User;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Platform\Support\Sheet;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ShareController
{
    public function __construct(private readonly Links $links) {}

    /** Programs that open a link to draw a preview. They are not visitors. The apps of LinkedIn, X and Facebook themselves are people, so their names are not here. */
    private const ROBOTS = '/(?<!cu)bot|crawl|spider|slurp|preview|facebookexternalhit|^whatsapp|telegram|pinterest\/|skypeuripreview|embedly|curl|wget|python|headless|monitor/i';

    /** Makes the member's own link, or one for a group they support, with the words that must stand first. */
    public function store(#[CurrentUser] User $user, Request $request): JsonResponse
    {
        $input = $request->validate(['path' => ['required', 'string', 'max:250', 'regex:#^/(property|agent|agency|suburb|for|thanks|groups)/[a-z0-9-]+$|^/$#'], 'title' => ['required', 'string', 'max:160'], 'for' => ['nullable', 'integer']]);
        $link = $this->links->make($user, $input['path'], $input['title'], $request->has('for') ? (int) $input['for'] : null);

        // The sharer's own browser, so opening their own link never counts as someone else.
        $visitor = $request->cookie(Trail::VISITOR);
        $visitor = is_string($visitor) && strlen($visitor) === 40 ? $visitor : Str::random(40);
        Trail::remember($user->id, Trail::mark($visitor));

        return response()->json($link)->withCookie(cookie(Trail::VISITOR, $visitor, 365 * 1440, sameSite: 'lax'));
    }

    public function follow(Request $request, LinkCard $cards, string $token): RedirectResponse|HttpResponse
    {
        $link = DB::table('share_links')->join('users', 'users.id', '=', 'user_id')->where('token', $token)->first(['share_links.id', 'user_id', 'by_user_id', 'path', 'share_code', 'users.name']);

        if ($link === null) {
            return redirect()->to('/');
        }

        // For a group, the member who shared it is the one whose own visits do not count.
        $sharer = $link->by_user_id ?? $link->user_id;
        // The page's own address comes from our table, never from the visitor, so this cannot send anyone elsewhere.
        $response = redirect()->to($link->path.($request->boolean('ask') ? '?ask=1' : ''));

        if (preg_match(self::ROBOTS, (string) $request->userAgent()) === 1) {
            $which = $request->query('c');
            $card = $cards->of((int) $sharer, $link->by_user_id === null ? null : (string) $link->name, (string) $link->path, is_string($which) ? $which : null);

            return $card === null ? $response : response()->view('share-card', ['card' => $card, 'address' => $request->fullUrl()])->header('Cache-Control', 'public, max-age=3600');
        }

        if ($request->userAgent() === null || $request->user()?->getAuthIdentifier() === $sharer) {
            return $response;
        }

        $visitor = $request->cookie(Trail::VISITOR);
        $visitor = is_string($visitor) && strlen($visitor) === 40 ? $visitor : Str::random(40);
        $mark = (string) Trail::mark($visitor);
        $member = $request->user();
        $member instanceof User && Trail::remember($member->id, $mark);

        // The sharer's own browser, also when they are signed out.
        if (DB::table('share_devices')->where(['user_id' => $sharer, 'visitor' => $mark])->exists()) {
            return $response;
        }

        DB::table('share_visits')->insertOrIgnore(['link_id' => $link->id, 'visitor' => $mark, 'day' => today()->toDateString(), 'place' => is_string($from = $request->query('p')) ? (Results::LETTERS[$from] ?? null) : null, 'created_at' => now()]);
        $keep = Trail::DAYS * 1440;
        $response->withCookie(cookie(Trail::VISITOR, $visitor, 365 * 1440, sameSite: 'lax'));

        // The first person who shared keeps the credit for 90 days. An invitation link that is opened later counts for joining.
        if (! $request->hasCookie(Trail::COOKIE)) {
            $response->withCookie(cookie(Trail::COOKIE, $token, $keep, sameSite: 'lax'));
        }

        return $request->hasCookie('sre_introducer') || $link->share_code === null ? $response : $response->withCookie(cookie('sre_introducer', $link->share_code, $keep, sameSite: 'lax'));
    }

    public function index(#[CurrentUser] User $user, Results $results): Response
    {
        $own = fn ($query) => $query->where('share_links.user_id', $user->id)->orWhere('by_user_id', $user->id);
        $mine = fn () => DB::table('share_visits')->join('share_links', 'share_links.id', '=', 'link_id')->where($own);
        $days = $mine()->where('day', '>=', today()->subDays(27)->toDateString())->selectRaw('day, count(*) as total')->groupBy('day')->pluck('total', 'day');
        $all = $results->of($user);

        return Inertia::render('sharing/index', [
            // Every line with money is there, so the lines always add up.
            'rows' => array_values(array_filter($all['rows'], fn (array $one, int $at): bool => $at < 200 || $one['id'] === null || $one['pending'] || $one['earned'], ARRAY_FILTER_USE_BOTH)),
            'pending' => $all['pending'], 'earned' => $all['earned'], 'hasMoney' => $all['hasMoney'], 'places' => $results->places($user),
            'shared' => DB::table('share_links')->where($own)->count(), 'people' => (int) $mine()->distinct()->count('visitor'), 'opened' => $mine()->count(), 'joined' => User::query()->where('introduced_by', $user->id)->count(),
            'days' => array_map(fn (int $ago): array => ['at' => $day = today()->subDays($ago)->toDateString(), 'total' => (int) ($days[$day] ?? 0)], range(27, 0)),
        ]);
    }

    public function table(#[CurrentUser] User $user, Results $results): StreamedResponse
    {
        return Sheet::download('sre-my-shares.csv', ['Page', 'Link', 'For', 'Opened', 'People', 'Joined', 'Asked', 'Booked', 'Came', 'Bought', 'Pending', 'Earned', 'Earned for', 'Last time'], array_map(fn (array $one): array => [
            $one['title'], $one['link'], $one['for'] ?? 'Me', $one['visits'], $one['people'], $one['joined'], ...array_values($one['steps']), $one['pending'] === null ? null : $one['pending'] / 100, $one['earned'] === null ? null : $one['earned'] / 100, implode('; ', $one['events']), $one['last'] === null ? null : CarbonImmutable::parse($one['last'])->setTimezone('Australia/Melbourne')->format('Y-m-d H:i'),
        ], $results->of($user)['rows']));
    }

    /** A sheet for a window or a board. The first line about earning is on it too. */
    public function print(#[CurrentUser] User $user, PublicHomes $homes, int $id): Response
    {
        $link = DB::table('share_links')->join('users', 'users.id', '=', 'share_links.user_id')->where('share_links.id', $id)->where(fn ($any) => $any->where('share_links.user_id', $user->id)->orWhere('by_user_id', $user->id))->first(['token', 'path', 'title', 'by_user_id', 'users.name as owner']) ?? abort(404);
        $home = preg_match('#^/property/(?:.+-)?(\d+)$#', $link->path, $found) === 1 ? $homes->find((int) $found[1]) : null;

        return Inertia::render('sharing/print', [
            'link' => url("/s/{$link->token}"), 'title' => $link->title, 'ad' => $this->links->ad($user, $link->by_user_id === null ? null : $link->owner, $link->path),
            'home' => $home === null ? null : ['photo' => $home->card['photos'][0] ?? null, 'price' => $home->card['price'], 'beds' => $home->beds, 'baths' => $home->baths, 'cars' => $home->cars],
        ]);
    }
}
