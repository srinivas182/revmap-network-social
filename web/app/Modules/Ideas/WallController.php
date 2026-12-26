<?php

declare(strict_types=1);

namespace App\Modules\Ideas;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** The Recognition wall: who helped, never with what. */
final class WallController
{
    public function index(Request $request): Response
    {
        $all = fn (): Builder => Thanks::query()->where('wall', 'yes');
        $rows = $all()->orderByDesc('live_on')->orderByDesc('id')->simplePaginate(24);

        return Inertia::render('ideas/wall', ['people' => array_map(fn (Thanks $one): array => $one->card(), $rows->items()), 'older' => $rows->nextPageUrl(), 'newer' => $rows->previousPageUrl(), 'total' => $all()->distinct()->count('user_id'), 'live' => Thanks::query()->distinct()->count('idea_id'), 'signedIn' => $request->user() !== null])
            ->withViewData(self::seo('Recognition wall', 'The people whose ideas made Social Real Estate better.', '/thanks'));
    }

    /** One person's own page, to share. It is gone the moment they take their name off. */
    public function show(string $token): Response
    {
        $one = Thanks::query()->where(['token' => $token, 'wall' => 'yes'])->firstOrFail();

        return Inertia::render('ideas/one', ['person' => $one->card()])->withViewData(self::seo("Thank you, {$one->name}", "{$one->name} helped make Social Real Estate better. {$one->message}", "/thanks/{$token}", false));
    }

    /** @return array{seo: array<string, mixed>} */
    private static function seo(string $title, string $words, string $path, bool $list = true): array
    {
        return ['seo' => ['title' => $title, 'description' => Str::limit($words, 158), 'url' => url($path), 'picture' => url('/share-picture.jpg'), 'list' => $list, 'data' => []]];
    }
}
