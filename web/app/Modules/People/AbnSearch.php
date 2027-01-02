<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Modules\Assistant\Contracts\Task;
use App\Modules\Assistant\Contracts\WebLook;
use Illuminate\Support\Facades\Cache;

/** What the public web says about an ABN, for the day that the register does not answer. A hint, never a decision. */
final readonly class AbnSearch
{
    private const RULES = 'You look up one Australian Business Number on the public web. Search for the number itself. Use only pages that show exactly this number. Never guess, and never use what you know without a page. '
        .'Answer with one JSON object and nothing else: {"found": true or false, "name": the legal name on the page or null, "trading": a business name on the page or null, "status": "Active", "Cancelled" or null, "state": such as "QLD" or null, "kind": such as "Australian Private Company" or null}. When no page shows this number, found is false and the rest is null.';

    public function __construct(private WebLook $web) {}

    /**
     * Only the number is sent: it is public. The name that the person typed stays here.
     *
     * @return array{found: bool, name: string|null, trading: string|null, status: string|null, state: string|null, kind: string|null, sources: list<array{title: string, url: string}>}|null
     */
    public function look(string $abn): ?array
    {
        return Cache::remember("abn-web:{$abn}", now()->addHours(12), function () use ($abn): ?array {
            $answer = $this->web->find(Task::AbnLook, self::RULES, 'ABN '.Abn::spaced($abn)." ({$abn})");
            $data = $answer === null || preg_match('/\{.*\}/s', $answer['text'], $json) !== 1 ? null : json_decode($json[0], true);

            if ($answer === null || ! is_array($data) || ! array_key_exists('found', $data)) {
                return null;
            }

            $word = fn (string $key): ?string => is_string($data[$key] ?? null) && trim($data[$key]) !== '' ? mb_substr(strip_tags(trim($data[$key])), 0, 120) : null;
            $isFound = $data['found'] === true && $word('name') !== null;

            return ['found' => $isFound, 'name' => $isFound ? $word('name') : null, 'trading' => $isFound ? $word('trading') : null, 'status' => $isFound ? $word('status') : null, 'state' => $isFound ? $word('state') : null, 'kind' => $isFound ? $word('kind') : null, 'sources' => $isFound ? $answer['sources'] : []];
        });
    }
}
