<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use App\Modules\Integrations\Contracts\Credentials;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Asks Eagle's Partner API which homes one agency has on the market. Read only. */
final class EagleAccount
{
    private const HOME = 'https://www.eagleagent.com.au/api/v3/partner_graphql';

    /** Eagle gives 50 a page. An agency with more than 10,000 homes means something is wrong. */
    private const PAGES = 200;

    public function __construct(private readonly Credentials $credentials) {}

    public function isReady(): bool
    {
        return $this->credentials->for('eagle') !== null;
    }

    /** @return array<string, string> Eagle's number => address */
    public function current(string $account): array
    {
        $token = $this->token();
        $found = [];
        $after = null;

        for ($page = 0; $page < self::PAGES; $page++) {
            $data = Http::withToken($token)->timeout(20)->connectTimeout(5)->retry(3, 1000, throw: false)->post(self::HOME, [
                'query' => 'query($accountId: ID!, $first: Int!, $after: String, $status: [String!]) { properties(accountId: $accountId, first: $first, after: $after, status: $status) { nodes { id formattedAddress } pageInfo { hasNextPage endCursor } } }',
                'variables' => ['accountId' => $account, 'first' => 50, 'after' => $after, 'status' => ['Current']],
            ])->throw()->json();

            $homes = $data['data']['properties'] ?? null;

            // A half answer must never look like "these homes are gone".
            if (! is_array($homes) || ! isset($homes['nodes'], $homes['pageInfo'])) {
                throw new RuntimeException('Eagle did not give a full answer.');
            }

            foreach ($homes['nodes'] as $home) {
                $found[(string) $home['id']] = (string) ($home['formattedAddress'] ?? '');
            }

            if (! $homes['pageInfo']['hasNextPage']) {
                return $found;
            }

            $after = $homes['pageInfo']['endCursor'];
        }

        throw new RuntimeException('Eagle sent more pages than expected.');
    }

    private function token(): string
    {
        $keys = $this->credentials->for('eagle') ?? throw new RuntimeException('Eagle is not switched on in Integrations.');

        // Eagle's pass lasts 24 hours. It is kept encrypted, and for less time than that.
        return Crypt::decryptString(Cache::remember('feeds.eagle-pass.'.hash('sha256', implode('|', $keys)), now()->addHours(20), fn (): string => Crypt::encryptString(
            (string) Http::withBasicAuth($keys['client_id'], $keys['client_secret'])->timeout(10)->connectTimeout(5)->post(self::HOME.'/token')->throw()->json('data.token'),
        )));
    }
}
