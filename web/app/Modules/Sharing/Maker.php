<?php

declare(strict_types=1);

namespace App\Modules\Sharing;

use App\Models\User;
use App\Modules\Sharing\Contracts\Post;
use App\Modules\Sharing\Contracts\Studio;
use App\Platform\Features\Features;
use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

final readonly class Maker implements Studio
{
    public function __construct(private Picture $picture, private Features $features, private Settings $settings) {}

    public function picture(Post $post, string $shape): string
    {
        return $this->picture->make($post, $shape);
    }

    public function words(string $title, string $hook, string $words, string $ask, array $points, array $tags, ?string $ad, string $name): array
    {
        return ReadyPost::make($title, $hook, $words, $ask, $points, $tags, $ad, $name);
    }

    public function reel(User $user, Post $post, string $link): array
    {
        if (! $this->features->enabled('sharing.reels', $user)) {
            return ['state' => 'none', 'link' => null];
        }

        $words = (string) preg_replace('#^https?://#', '', $link);
        $mark = hash('sha256', $post->mark().$words);
        $row = DB::table('share_reels')->where('mark', $mark)->first(['id', 'state', 'token', 'created_at']);

        // One that failed, or that waited too long, may be asked for again.
        if ($row !== null && ($row->state === 'failed' || ($row->state === 'making' && now()->subMinutes(15)->gt($row->created_at)))) {
            DB::table('share_reels')->where('id', $row->id)->delete();
            $row = null;
        }

        if ($row !== null) {
            return ['state' => (string) $row->state, 'link' => $row->state === 'ready' ? URL::temporarySignedRoute('share.reel', now()->addDay(), ['token' => $row->token]) : null];
        }

        if (DB::table('share_reels')->where('user_id', $user->id)->where('created_at', '>=', now()->subDay())->count() >= (int) $this->settings->get('sharing.reels-day')) {
            return ['state' => 'limit', 'link' => null];
        }

        $isNew = DB::table('share_reels')->insertOrIgnore(['mark' => $mark, 'user_id' => $user->id, 'token' => Str::random(40), 'created_at' => now()]) === 1;
        $isNew && MakeReel::dispatch($mark, $post, $words);

        return ['state' => 'making', 'link' => null];
    }
}
