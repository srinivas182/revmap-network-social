<?php

declare(strict_types=1);

namespace App\Modules\Sharing;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

final class ShareController
{
    /** Programs that open a link to draw a preview. They are not visitors. */
    private const ROBOTS = '/bot|crawl|spider|slurp|preview|facebookexternalhit|facebot|whatsapp|telegram|twitter|linkedin|pinterest|slack|discord|skype|embed|curl|wget|python|headless|monitor/i';

    public function store(#[CurrentUser] User $user, Request $request): JsonResponse
    {
        $input = $request->validate(['path' => ['required', 'string', 'max:250', 'regex:#^/(property|agent|agency|suburb|for|thanks)/[a-z0-9-]+$|^/$#'], 'title' => ['required', 'string', 'max:160']]);
        $key = ['user_id' => $user->id, 'path' => $input['path']];
        DB::table('share_links')->insertOrIgnore([...$key, 'token' => Str::random(10), 'title' => $input['title'], 'created_at' => now()]);

        // The sharer's own browser, so opening their own link never counts as someone else.
        $visitor = $request->cookie(Trail::VISITOR);
        $visitor = is_string($visitor) && strlen($visitor) === 40 ? $visitor : Str::random(40);
        Trail::remember($user->id, Trail::mark($visitor));

        return response()->json(['link' => url('/s/'.DB::table('share_links')->where($key)->value('token'))])->withCookie(cookie(Trail::VISITOR, $visitor, 365 * 1440, sameSite: 'lax'));
    }

    public function follow(Request $request, string $token): RedirectResponse
    {
        $link = DB::table('share_links')->join('users', 'users.id', '=', 'user_id')->where('token', $token)->first(['share_links.id', 'user_id', 'path', 'share_code']);

        if ($link === null) {
            return redirect()->to('/');
        }

        // The page's own address comes from our table, never from the visitor, so this cannot send anyone elsewhere.
        $response = redirect()->to($link->path.($request->boolean('ask') ? '?ask=1' : ''));

        if (preg_match(self::ROBOTS, (string) $request->userAgent()) === 1 || $request->userAgent() === null || $request->user()?->getAuthIdentifier() === $link->user_id) {
            return $response;
        }

        $visitor = $request->cookie(Trail::VISITOR);
        $visitor = is_string($visitor) && strlen($visitor) === 40 ? $visitor : Str::random(40);
        $mark = (string) Trail::mark($visitor);
        $member = $request->user();
        $member instanceof User && Trail::remember($member->id, $mark);

        // The sharer's own browser, also when they are signed out.
        if (DB::table('share_devices')->where(['user_id' => $link->user_id, 'visitor' => $mark])->exists()) {
            return $response;
        }

        DB::table('share_visits')->insertOrIgnore(['link_id' => $link->id, 'visitor' => $mark, 'day' => today()->toDateString(), 'created_at' => now()]);
        $keep = Trail::DAYS * 1440;
        $response->withCookie(cookie(Trail::VISITOR, $visitor, 365 * 1440, sameSite: 'lax'));

        // The first person who shared keeps the credit for 90 days, the same rule as for joining.
        if (! $request->hasCookie(Trail::COOKIE)) {
            $response->withCookie(cookie(Trail::COOKIE, $token, $keep, sameSite: 'lax'));
        }

        return $request->hasCookie('sre_introducer') || $link->share_code === null ? $response : $response->withCookie(cookie('sre_introducer', $link->share_code, $keep, sameSite: 'lax'));
    }

    public function index(#[CurrentUser] User $user): Response
    {
        $mine = fn () => DB::table('share_visits')->join('share_links', 'share_links.id', '=', 'link_id')->where('user_id', $user->id);
        $days = $mine()->where('day', '>=', today()->subDays(27)->toDateString())->selectRaw('day, count(*) as total')->groupBy('day')->pluck('total', 'day');
        $links = DB::table('share_links')->where('user_id', $user->id)->leftJoin('share_visits', 'share_visits.link_id', '=', 'share_links.id')
            ->selectRaw('share_links.id, token, path, title, share_links.created_at, count(share_visits.id) as visits, count(distinct visitor) as people, max(share_visits.created_at) as last')->groupBy('share_links.id')->orderByRaw('count(share_visits.id) desc')->orderByDesc('share_links.id')->limit(100)->get();

        return Inertia::render('sharing/index', [
            'links' => $links->map(fn (stdClass $one): array => ['id' => $one->id, 'link' => url("/s/{$one->token}"), 'path' => $one->path, 'title' => $one->title, 'visits' => (int) $one->visits, 'people' => (int) $one->people, 'last' => $one->last === null ? null : CarbonImmutable::parse($one->last)->toIso8601String()]),
            'shared' => DB::table('share_links')->where('user_id', $user->id)->count(), 'people' => (int) $mine()->distinct()->count('visitor'), 'joined' => User::query()->where('introduced_by', $user->id)->count(),
            'days' => array_map(fn (int $ago): array => ['at' => $day = today()->subDays($ago)->toDateString(), 'total' => (int) ($days[$day] ?? 0)], range(27, 0)),
        ]);
    }
}
