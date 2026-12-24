<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use App\Models\User;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Listings\Contracts\PublicHomes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** Saved replies with the blanks filled in. */
final class Replies
{
    public const BLANKS = ['first_name' => 'Their first name', 'home' => 'The address', 'price' => 'The price as it shows', 'next_open' => 'The next open home', 'link' => 'A link to the home', 'agent' => 'Your first name'];

    /** Where everyone starts, until they save their own. */
    private const START = [
        ['Next open home', 'Hi {first_name}, thanks for asking about {home}. The next open home is {next_open}. Would you like to come?'],
        ['Price', "Hi {first_name}, {home} is listed at {price}. Would you like to see it?\n\n{agent}"],
        ['Ask to call', 'Hi {first_name}, happy to help with {home}. When is a good time to call you?'],
    ];

    public function __construct(private readonly PublicHomes $homes, private readonly OpenTimes $times) {}

    /** @return Builder<SavedReply> */
    public function of(User $user, ?int $agency): Builder
    {
        return SavedReply::query()->where(fn (Builder $any) => $any->where('user_id', $user->id)->when($agency !== null, fn (Builder $query) => $query->orWhere('agency_id', $agency)));
    }

    /** @return list<array{id: int, title: string, words: string}> */
    public function ready(User $user, ?int $agency, Thread $thread): array
    {
        $saved = $this->of($user, $agency)->orderByDesc('used')->orderBy('title')->limit(30)->get()->map(fn (SavedReply $one): array => ['id' => $one->id, 'title' => $one->title, 'words' => $one->words])->all();
        $all = $saved !== [] ? $saved : array_map(fn (array $one): array => ['id' => 0, 'title' => $one[0], 'words' => $one[1]], $thread->topic === 'home' ? self::START : array_slice(self::START, 2));
        $blanks = $this->blanks($user, $thread);

        return array_values(array_map(fn (array $one): array => [...$one, 'words' => strtr($one['words'], $blanks)], $all));
    }

    /** @return array<string, string> what we do not know stays visible, so nobody sends an empty place */
    private function blanks(User $user, Thread $thread): array
    {
        $home = $thread->topic === 'home' && $thread->subject_id !== null ? $this->homes->find($thread->subject_id) : null;
        $next = $home === null ? null : ($this->times->next($home->id)[0] ?? null);

        return [
            '{first_name}' => Str::before($thread->name, ' '), '{agent}' => $user->firstName(), '{home}' => $thread->topic === 'home' ? $thread->about : '[home]', '{price}' => (string) ($home->card['price'] ?? '[price]'),
            '{next_open}' => $next === null ? '[next open home]' : $next->start->setTimezone($next->home->zone)->format('l j F, g:i a'), '{link}' => $home === null ? '[link]' : url("/property/{$home->id}"),
        ];
    }
}
