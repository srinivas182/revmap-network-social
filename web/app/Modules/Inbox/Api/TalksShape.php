<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Api;

use App\Platform\Api\HomeCard;
use App\Platform\Api\Shape;

/** The list, and one conversation when it is open. */
final class TalksShape implements Shape
{
    public function of(array $page): array
    {
        $open = $page['thread'];

        return [
            'talks' => array_map(fn (array $one): array => array_combine($keys = ['id', 'kind', 'name', 'about', 'words', 'isOurs', 'at', 'isNew', 'waits'], array_map(fn (string $key): mixed => $one[$key], $keys)), $page['threads']),
            'talk' => $open === null ? null : [
                ...array_combine($keys = ['id', 'kind', 'side', 'name', 'about', 'isClosed', 'isBlocked', 'canBlock', 'hasOlder', 'seenTo'], array_map(fn (string $key): mixed => $open[$key], $keys)),
                'home' => $open['home'] === null ? null : (int) basename((string) $open['home']), 'lead' => $open['lead'] === null ? null : (int) basename((string) $open['lead']), 'messages' => self::messages($open['messages']),
            ],
            'replies' => array_map(fn (array $one): array => ['id' => $one['id'], 'title' => $one['title'], 'words' => $one['words']], $page['replies'] ?? []),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $all
     * @return list<array<string, mixed>>
     */
    public static function messages(array $all): array
    {
        return array_map(fn (array $one): array => [
            ...array_combine($keys = ['id', 'key', 'side', 'isOurs', 'isMine', 'who', 'words', 'isGone', 'at', 'warn'], array_map(fn (string $key): mixed => $one[$key], $keys)), 'home' => HomeCard::of($one['home']),
            'files' => array_map(fn (array $file): array => ['id' => $file['id'], 'name' => $file['name'], 'size' => $file['size'], 'isPicture' => $file['isPicture'], 'link' => url('/api/v1/talks/files/'.$file['id'])], $one['files']),
        ], $all);
    }
}
