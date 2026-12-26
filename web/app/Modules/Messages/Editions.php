<?php

declare(strict_types=1);

namespace App\Modules\Messages;

use App\Modules\Messages\Contracts\Letter;
use Illuminate\Support\Facades\Cache;

/** Finds the words of HQ for an email of the platform. */
final class Editions
{
    private const CACHE = 'messages.editions';

    /** @return array{subject: string, blocks: list<array<string, mixed>>}|null null: the usual words */
    public static function for(Letter $letter): ?array
    {
        return $letter->key === null ? null : (self::all()[$letter->key] ?? null);
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE);
    }

    /** @return array<string, array{subject: string, blocks: list<array<string, mixed>>}> */
    private static function all(): array
    {
        return Cache::remember(self::CACHE, 300, fn (): array => Edition::query()->whereNotNull('key')->where('is_on', true)->get()->mapWithKeys(fn (Edition $one): array => [(string) $one->key => ['subject' => $one->subject, 'blocks' => $one->blocks]])->all());
    }
}
