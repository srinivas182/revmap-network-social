<?php

declare(strict_types=1);

namespace App\Modules\Sharing;

use App\Models\User;
use App\Modules\Assistant\Contracts\AiDesk;
use App\Modules\Assistant\Contracts\Task;
use App\Modules\Social\Contracts\SocialPosts;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Ready posts that invite people, for each role. */
final class InviteController
{
    private const RULES = 'You write one short post for a person in Australia who invites friends to Social Real Estate, a website for homes to buy, rent and share. Keep the meaning of the example and use only its facts. Never promise money, a reward, a price, a sale or a result, and never say that people earn by joining or by inviting others. No hashtags, no link, at most one emoji. Plain, warm English. Output only the post. ';

    public function __construct(private readonly Links $links, private readonly AiDesk $desk, private readonly SocialPosts $social, private readonly CurrentRole $current) {}

    public function index(#[CurrentUser] User $user): Response
    {
        $isAd = array_map(fn (string $who): bool => $this->links->ad($user, null, "/for/{$who}") !== null, array_combine($all = array_keys(Invites::WHO), $all));
        $paths = array_map(fn (string $who): string => "/for/{$who}", array_keys(Invites::WHO));
        $came = DB::table('share_links')->leftJoin('share_visits', 'share_visits.link_id', '=', 'share_links.id')->where('user_id', $user->id)->whereIn('path', $paths)->selectRaw('path, count(distinct visitor) as people')->groupBy('path')->pluck('people', 'path');
        $joined = DB::table('share_joins')->join('share_links', 'share_links.id', '=', 'link_id')->where('share_links.user_id', $user->id)->whereIn('path', $paths)->selectRaw('path, count(*) as total')->groupBy('path')->pluck('total', 'path');

        return Inertia::render('sharing/invite', [
            'first' => match ($this->current->get()?->role) {
                // Most agents want to be seen by people who sell.
                Role::Agent, Role::Agency, Role::Staff => 'sellers', Role::Community => 'community', Role::Socialiser, Role::Buyer, Role::BuyersAgent, Role::PropertyManager => 'buyers', default => 'agents',
            },
            'reasons' => MoreInvites::REASONS,
            'who' => array_map(fn (string $key): array => ['key' => $key, 'label' => Invites::WHO[$key], 'came' => (int) ($came["/for/{$key}"] ?? 0), 'joined' => (int) ($joined["/for/{$key}"] ?? 0)], array_keys(Invites::WHO)),
            'posts' => array_map(fn (array $one): array => [...$one, 'picture' => Invites::picture($one['key'], 'square', $isAd[$one['who']], true)], Invites::all()),
        ]);
    }

    public function kit(#[CurrentUser] User $user, Request $request, string $key): JsonResponse
    {
        $post = Invites::find($key) ?? abort(404);
        $for = $request->validate(['for' => ['nullable', 'integer']])['for'] ?? null;
        $made = $this->links->make($user, "/for/{$post['who']}", 'Invitation for '.strtolower(Invites::WHO[$post['who']]), $for === null ? null : (int) $for);

        return response()->json([...$made, 'social' => $this->social->accounts($user), 'card' => $key, 'title' => $post['title'], 'tag' => null, 'reel' => false, 'texts' => Invites::texts($key), 'posts' => Invites::posts($key, $made['ad'], $user->name), 'pictures' => array_map(fn (string $shape): string => Invites::picture($key, $shape, $made['ad'] !== null), array_combine($shapes = array_keys(InvitePicture::SHAPES), $shapes)), 'ai' => $this->desk->offer($user, null)]);
    }

    public function now(#[CurrentUser] User $user, Request $request, string $key): JsonResponse
    {
        $post = Invites::find($key) ?? abort(404);
        $input = $request->validate(EarnController::NOW, EarnController::NOW_WORDS);
        $made = $this->links->make($user, "/for/{$post['who']}", 'Invitation for '.strtolower(Invites::WHO[$post['who']]), isset($input['for']) ? (int) $input['for'] : null);

        return response()->json($this->social->post($user, array_values(array_map(intval(...), $input['accounts'])), EarnController::words(Invites::posts($key, $made['ad'], $user->name), $input['own'] ?? null, $made['ad']), fn (string $place): string => Networks::link($made['link'], $place, $key), $post['title'], Invites::picture($key, 'square', $made['ad'] !== null), $input['key']));
    }

    /** One press on a sign under a post: the link is made, and the place opens with the post in it. */
    public function to(#[CurrentUser] User $user, string $key, string $place): RedirectResponse
    {
        $post = Invites::find($key) ?? abort(404);
        $made = $this->links->make($user, "/for/{$post['who']}", 'Invitation for '.strtolower(Invites::WHO[$post['who']]), null);

        return redirect()->away(Networks::address($place, Networks::link($made['link'], $place, $key), Invites::posts($key, $made['ad'], $user->name)));
    }

    public function write(#[CurrentUser] User $user, Request $request, string $key): JsonResponse
    {
        $post = Invites::find($key) ?? abort(404);
        $where = $request->validate(['where' => ['required', Rule::in(array_keys(EarnController::PLACES))]])['where'];
        [, $how, $words] = EarnController::PLACES[$where];
        $plain = Invites::texts($key)[$where];
        $reply = $this->desk->ask($user, null, Task::PostDraft, self::RULES.$how, "For: {$post['who']}\nExample: {$post['title']} {$post['about']} {$post['words']}", $words);

        return response()->json(['text' => trim($reply->text ?? $plain), 'byAi' => $reply->text !== null, 'left' => $reply->left, 'problem' => $reply->state === 'off' ? null : $reply->problem()]);
    }

    /** The logo of SRE, for every page that has no photo of its own. */
    public function plain(InvitePicture $pictures): HttpResponse
    {
        $bytes = base64_decode((string) Cache::remember('share.plain.'.InvitePicture::VERSION, now()->addWeek(), fn (): string => base64_encode($pictures->plain())), true);

        return response((string) $bytes, 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'public, max-age=604800']);
    }

    /** The same picture for everyone, so it is drawn once and kept for a week. */
    public function picture(Request $request, InvitePicture $pictures, string $key, string $shape): HttpResponse
    {
        $post = Invites::find($key);
        abort_if($post === null || ! array_key_exists($shape, InvitePicture::SHAPES), 404);
        [$isAd, $isSmall] = [$request->boolean('ad'), $request->boolean('small')];
        $bytes = base64_decode((string) Cache::remember('invite.'.InvitePicture::VERSION.".{$key}.{$shape}.".substr(md5($post['title'].$post['about']), 0, 6).'.'.($isAd ? 'ad' : 'plain').($isSmall ? '.small' : ''), now()->addWeek(), fn (): string => base64_encode($pictures->make($post, $shape, $isAd, $isSmall ? 540 : null))), true);

        return response((string) $bytes, 200, ['Content-Type' => 'image/jpeg', 'Content-Disposition' => "inline; filename=\"social-real-estate-{$key}-{$shape}.jpg\"", 'Cache-Control' => 'public, max-age=604800']);
    }
}
