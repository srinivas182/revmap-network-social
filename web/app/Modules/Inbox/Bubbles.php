<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use App\Models\User;
use App\Modules\Listings\Contracts\PublicHomes;
use Closure;

/** Messages in the form a page draws them. */
final class Bubbles
{
    public const PAGE = 40;

    public function __construct(private readonly PublicHomes $homes) {}

    /**
     * @param  Closure(int): string  $file  the address of a file, for whoever reads this
     * @return array{messages: list<array<string, mixed>>, hasOlder: bool}
     */
    public function of(Thread $thread, ?User $reader, Side $side, Closure $file, int $after = 0, ?int $before = null): array
    {
        $rows = $thread->messages()->with(['files', 'user:id,name'])->when($side !== Side::Support, fn ($query) => $query->where('side', '!=', Side::Note->value))
            ->when($after > 0, fn ($query) => $query->where('id', '>', $after))->when($before !== null, fn ($query) => $query->where('id', '<', $before))->orderByDesc('id')->limit(self::PAGE + 1)->get();
        $homes = [];

        foreach ($rows->pluck('home_id')->filter()->unique() as $id) {
            $homes[$id] = $this->homes->find((int) $id)?->card;
        }

        return ['hasOlder' => $rows->count() > self::PAGE, 'messages' => array_values($rows->take(self::PAGE)->reverse()->map(function (Message $one) use ($side, $file, $homes, $reader): array {
            $isGone = $one->removed_at !== null;
            $isOurs = $one->side === $side;

            return [
                'id' => $one->id, 'key' => $one->key, 'side' => $one->side->value, 'isOurs' => $isOurs, 'isMine' => $reader !== null && $one->user_id === $reader->id, 'who' => $one->side === Side::Support && $side !== Side::Support ? ($one->user === null ? 'SRE Support' : "{$one->user->firstName()} from SRE") : $one->user?->name,
                'words' => $isGone ? null : $one->words, 'isGone' => $isGone, 'byEmail' => $one->by_email, 'isAuto' => $one->is_auto, 'at' => $one->created_at->toIso8601String(), 'warn' => ! $isGone && ! $isOurs && $one->side !== Side::Event && $one->asksForMoney(),
                'home' => $isGone || $one->home_id === null ? null : ($homes[$one->home_id] ?? null),
                'files' => $isGone ? [] : $one->files->map(fn (MessageFile $one): array => ['id' => $one->id, 'name' => $one->name, 'size' => $one->size, 'isPicture' => $one->mime === 'image/webp', 'link' => $file($one->id)])->values()->all(),
            ];
        })->all())];
    }
}
