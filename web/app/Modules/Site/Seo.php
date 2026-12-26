<?php

declare(strict_types=1);

namespace App\Modules\Site;

use Illuminate\Support\Str;

/** What a search engine, an AI assistant and a shared link read about a page. */
final class Seo
{
    /**
     * @param  list<array<string, mixed>>  $data  schema.org facts. Only what the page itself also shows.
     * @return array{seo: array<string, mixed>}
     */
    public static function view(string $title, string $description, string $path, ?string $picture = null, array $data = [], bool $list = true): array
    {
        return ['seo' => [
            'title' => $title, 'description' => Str::limit(trim((string) preg_replace('/\s+/', ' ', $description)), 158), 'url' => url($path), 'picture' => $picture === null ? url('/share-picture.jpg') : url($picture), 'list' => $list,
            'data' => array_map(fn (array $one): array => ['@context' => 'https://schema.org', ...self::tidy($one)], $data),
        ]];
    }

    /**
     * @param  list<array{0: string, 1: string}>  $steps  name and path
     * @return array<string, mixed>
     */
    public static function crumbs(array $steps): array
    {
        return ['@type' => 'BreadcrumbList', 'itemListElement' => array_map(fn (int $at, array $one): array => ['@type' => 'ListItem', 'position' => $at + 1, 'name' => $one[0], 'item' => url($one[1])], array_keys($steps), $steps)];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function tidy(array $data): array
    {
        return array_filter(array_map(fn (mixed $one): mixed => is_array($one) ? self::tidy($one) : $one, $data), fn (mixed $one): bool => $one !== null && $one !== []);
    }
}
