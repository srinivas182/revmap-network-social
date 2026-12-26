<?php

declare(strict_types=1);

namespace App\Modules\Social;

use App\Models\User;
use App\Modules\Integrations\Contracts\Credentials;
use App\Modules\Social\Contracts\SocialPosts;
use App\Platform\Features\Features;
use App\Platform\Settings\Settings;
use Illuminate\Validation\ValidationException;

final readonly class Poster implements SocialPosts
{
    public function __construct(private Features $features, private Settings $settings, private Credentials $keys) {}

    /** @return array{meta: bool, linkedin: bool} */
    public function doors(): array
    {
        return ['meta' => $this->keys->for('meta-posts') !== null, 'linkedin' => $this->keys->for('linkedin-posts') !== null];
    }

    public function isOpen(User $user): bool
    {
        return $this->features->enabled('module.social', $user) && in_array(true, $this->doors(), true);
    }

    public function accounts(User $user): ?array
    {
        return $this->isOpen($user) ? array_values(Account::query()->where('user_id', $user->id)->orderBy('place')->orderBy('name')->get()->map(fn (Account $one): array => ['id' => $one->id, 'place' => $one->place, 'name' => $one->name, 'isBroken' => $one->isBroken()])->all()) : null;
    }

    public function post(User $user, array $accounts, array $words, callable $link, string $title, string $picture, string $key): array
    {
        $this->isOpen($user) || abort(404);
        $mine = Account::query()->where('user_id', $user->id)->whereKey($accounts)->get()->reject(fn (Account $one): bool => $one->isBroken());
        $mine->isNotEmpty() || throw ValidationException::withMessages(['accounts' => 'Choose an account that is connected.']);
        $most = (int) $this->settings->get('social.day');
        SocialPost::query()->where('user_id', $user->id)->where('created_at', '>', now()->subDay())->count() + $mine->count() <= $most || throw ValidationException::withMessages(['accounts' => "You can post {$most} times in a day."]);

        return array_values($mine->map(function (Account $one) use ($user, $words, $link, $title, $picture, $key): int {
            $post = SocialPost::query()->firstOrCreate(['user_id' => $user->id, 'account_id' => $one->id, 'key' => $key], ['place' => $one->place, 'name' => $one->name, 'title' => mb_substr($title, 0, 160), 'words' => $words[$one->place] ?? $words['facebook'] ?? '{link}', 'link' => $link($one->place), 'picture' => $picture]);
            $post->wasRecentlyCreated && SendPost::dispatch($post->id);

            return $post->id;
        })->all());
    }
}
