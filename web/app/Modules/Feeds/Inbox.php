<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** Takes a file, keeps it exactly as it came, and answers at once. Reading happens in the background. */
final class Inbox
{
    public const MOST_BYTES = 50 * 1024 * 1024;

    public function take(string $body, string $way, ?string $name = null, ?Connection $connection = null): Message
    {
        if (trim($body) === '') {
            throw new InvalidArgumentException('The file is empty.');
        }

        $message = new Message(['way' => $way, 'name' => $name === null ? null : mb_substr($name, 0, 200), 'connection_id' => $connection?->id, 'size' => strlen($body)]);
        $message->id = strtolower((string) Str::ulid());
        $message->path = 'feeds/'.now()->format('Y/m/d')."/{$message->id}.".(str_starts_with($way, 'soldly') ? 'json' : 'xml').'.gz';
        Storage::disk('local')->put($message->path, (string) gzencode($body, 6));
        $message->save();
        ReadMessage::dispatch($message->id)->afterCommit();

        return $message;
    }
}
