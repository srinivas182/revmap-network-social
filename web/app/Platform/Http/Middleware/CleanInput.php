<?php

declare(strict_types=1);

namespace App\Platform\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Attackers send broken letters and lists where a word belongs, to make a page fall over and show something.
 * This takes them out once, before any page reads them. What a machine signed stays as it came: getContent() is not touched.
 */
final class CleanInput
{
    /** Only these may be a list in an address: the filters of the search, and a few keys at once. */
    private const LISTS = ['has', 'places', 'kinds', 'types', 'not', 'features', 'words', 'ids'];

    public function handle(Request $request, Closure $next): Response
    {
        $asked = $request->query->all();
        $request->query->replace($this->clean(array_filter($asked, fn (mixed $one, int|string $key): bool => ! is_array($one) || in_array($key, self::LISTS, true), ARRAY_FILTER_USE_BOTH)));
        $body = $request->isJson() ? $request->json() : $request->request;

        // For a GET both are the same bag, and it is clean already.
        if ($body !== $request->query) {
            $body->replace($this->clean($body->all()));
        }

        foreach (['User-Agent', 'Referer', 'Accept-Language'] as $name) {
            $request->headers->has($name) && $request->headers->set($name, $this->word((string) $request->headers->get($name)));
        }

        return $next($request);
    }

    /**
     * @param  array<array-key, mixed>  $all
     * @return array<array-key, mixed>
     */
    private function clean(array $all): array
    {
        $clean = [];

        foreach ($all as $key => $one) {
            $clean[is_string($key) ? $this->word($key) : $key] = match (true) {
                is_string($one) => $this->word($one),
                is_array($one) => $this->clean($one),
                default => $one,
            };
        }

        return $clean;
    }

    private function word(string $one): string
    {
        return str_replace("\0", '', mb_check_encoding($one, 'UTF-8') ? $one : mb_scrub($one, 'UTF-8'));
    }
}
