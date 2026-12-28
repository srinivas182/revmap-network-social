<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Modules\Integrations\Contracts\Credentials;
use App\Modules\Integrations\Contracts\StripeVersion;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** Talks to Stripe. A card or account number never passes through here: people type it on Stripe's own page. */
final class Stripe
{
    public function __construct(private readonly Credentials $credentials) {}

    public function isReady(): bool
    {
        return isset($this->credentials->for('stripe')['secret_key']);
    }

    /** With a test key the person at the screen is a tester, and may read what Stripe said. */
    public function isTest(): bool
    {
        return preg_match('/^(sk|rk)_test_/', $this->credentials->for('stripe')['secret_key'] ?? '') === 1;
    }

    /** @return array<string, mixed> */
    public function get(string $path): array
    {
        return $this->read($this->http()->get("https://api.stripe.com/v1/{$path}"));
    }

    /**
     * @param  array<string, mixed>  $with
     * @param  string  $once  the same words never do the same thing twice, even after a lost answer
     * @return array<string, mixed>
     */
    public function post(string $path, array $with, string $once): array
    {
        return $this->read($this->http()->withHeaders(['Idempotency-Key' => $once.'-'.substr(hash('sha256', (string) config('app.key')), 0, 8)])->asForm()->post("https://api.stripe.com/v1/{$path}", self::plain($with)));
    }

    /**
     * News is believed only when Stripe signed it in the last five minutes.
     *
     * @return array<string, mixed>|null
     */
    public function news(string $body, string $signature): ?array
    {
        $secret = $this->credentials->for('stripe')['webhook_secret'] ?? null;
        preg_match('/(?:^|,)t=(\d+)/', $signature, $time);
        preg_match_all('/(?:^|,)v1=([0-9a-f]{64})/', $signature, $marks);

        if ($secret === null || $time === [] || abs(now()->getTimestamp() - (int) $time[1]) > 300) {
            return null;
        }

        $right = hash_hmac('sha256', "{$time[1]}.{$body}", $secret);

        foreach ($marks[1] as $mark) {
            if (hash_equals($right, $mark)) {
                $news = json_decode($body, true);

                return is_array($news) ? $news : null;
            }
        }

        return null;
    }

    private function http(): PendingRequest
    {
        return Http::withToken($this->credentials->for('stripe')['secret_key'] ?? throw new StripeRefused('Stripe is not switched on.'))->withHeaders(['Stripe-Version' => StripeVersion::NOW])->timeout(30)->connectTimeout(8)->withoutRedirecting();
    }

    /** @return array<string, mixed> */
    private function read(Response $response): array
    {
        if ($response->clientError() && $response->status() !== 429) {
            throw new StripeRefused(mb_substr((string) $response->json('error.message', 'Stripe refused this.'), 0, 190), $response->json('error.decline_code') ?? $response->json('error.code'), $response->status());
        }

        return (array) $response->throw()->json();
    }

    /**
     * @param  array<array-key, mixed>  $with
     * @return array<array-key, mixed>
     */
    private static function plain(array $with): array
    {
        return array_map(fn (mixed $one): mixed => is_array($one) ? self::plain($one) : (is_bool($one) ? ($one ? 'true' : 'false') : $one), array_filter($with, fn (mixed $one): bool => $one !== null));
    }
}
