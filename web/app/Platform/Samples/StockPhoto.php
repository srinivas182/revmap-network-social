<?php

declare(strict_types=1);

namespace App\Platform\Samples;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Real photos for the samples, from Unsplash. Its license allows free use, also for business, without a name beside it.
 * The test server fetches them itself, so no photo is ever kept in the code.
 */
final class StockPhoto
{
    /** @var array<string, string|null> */
    private static array $kept = [];

    public static function forget(): void
    {
        self::$kept = [];
    }

    /** A photo of a home, wide, as a JPG. Null when the internet does not answer. */
    public static function home(string $id): ?string
    {
        return self::fetch($id, ['w' => 1500, 'h' => 1000, 'fit' => 'crop']);
    }

    /** A small picture for an advert. */
    public static function advert(string $id): ?string
    {
        return self::fetch($id, ['w' => 960, 'h' => 540, 'fit' => 'crop']);
    }

    /** The face of a person, square. */
    public static function face(string $id): ?string
    {
        return self::fetch($id, ['w' => 640, 'h' => 640, 'fit' => 'facearea', 'facepad' => 3]);
    }

    /** @param array<string, int|string> $how */
    private static function fetch(string $id, array $how): ?string
    {
        if (! array_key_exists($id, self::$kept)) {
            self::$kept[$id] = self::ask($id, $how);
        }

        return self::$kept[$id];
    }

    /** @param array<string, int|string> $how */
    private static function ask(string $id, array $how): ?string
    {
        try {
            $answer = Http::timeout(20)->retry(2, 500, throw: false)->get("https://images.unsplash.com/photo-{$id}", [...$how, 'q' => 80, 'fm' => 'jpg']);

            return $answer->successful() && str_starts_with((string) $answer->header('Content-Type'), 'image/') ? $answer->body() : null;
        } catch (Throwable) {
            return null;
        }
    }
}
