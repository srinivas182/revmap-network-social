<?php

declare(strict_types=1);

namespace App\Modules\Payouts;

use App\Modules\Integrations\Contracts\Credentials;
use App\Modules\Integrations\Contracts\StripeVersion;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** Talks to Stripe about accounts of members, transfers and payouts, and only this. It decides nothing. */
final readonly class StripeConnect
{
    public function __construct(private Credentials $credentials) {}

    public function isLive(): bool
    {
        return preg_match('/^(sk|rk)_live_/', $this->credentials->for('stripe')['secret_key'] ?? '') === 1;
    }

    /**
     * @param  array<string, scalar>  $query
     * @return array<string, mixed>
     */
    public function get(string $path, array $query = [], ?string $as = null): array
    {
        return $this->read($this->http($as)->get("https://api.stripe.com/v1/{$path}", $query));
    }

    /**
     * @param  array<string, mixed>  $with
     * @param  string  $once  the same words never do the same thing twice, even after a lost answer
     * @return array<string, mixed>
     */
    public function post(string $path, array $with, string $once, ?string $as = null): array
    {
        return $this->read($this->http($as)->withHeaders(['Idempotency-Key' => $once.'-'.substr(hash('sha256', (string) config('app.key')), 0, 8)])->asForm()->post("https://api.stripe.com/v1/{$path}", $with));
    }

    private function http(?string $as): PendingRequest
    {
        $key = $this->credentials->for('stripe')['secret_key'] ?? throw new Refused('Stripe is not switched on.');

        return Http::withToken($key)->withHeaders(['Stripe-Version' => StripeVersion::NOW, ...($as === null ? [] : ['Stripe-Account' => $as])])->timeout(25)->connectTimeout(6)->withoutRedirecting();
    }

    /** @return array<string, mixed> */
    private function read(Response $answer): array
    {
        // Too busy or broken: the same step again later. Anything else is a real no.
        if ($answer->clientError() && ! in_array($answer->status(), [408, 409, 429], true)) {
            throw new Refused(mb_substr((string) $answer->json('error.message', "Stripe answered {$answer->status()}."), 0, 300), (string) $answer->json('error.code', (string) $answer->status()));
        }

        return (array) $answer->throw()->json();
    }
}
