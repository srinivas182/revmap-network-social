<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use App\Modules\Integrations\Contracts\Credentials;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** Talks to Soldly for one agency or agent. The contract is docs/soldly.md. */
final class Soldly
{
    public const SCOPES = 'listings:read changes agency:read listings:status enquiries:write webhooks';

    public function __construct(private readonly Credentials $credentials) {}

    public function isReady(): bool
    {
        return $this->credentials->for('soldly') !== null;
    }

    public static function back(): string
    {
        return url('/crm/soldly/back');
    }

    /** Where the person signs in to Soldly and says yes. */
    public function door(string $state, string $verifier, string $who): string
    {
        return $this->keys()['address'].'/oauth/authorize?'.http_build_query([
            'response_type' => 'code', 'client_id' => $this->keys()['client_id'], 'redirect_uri' => self::back(), 'scope' => self::SCOPES, 'state' => $state,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256', 'who' => $who,
        ], encoding_type: PHP_QUERY_RFC3986);
    }

    /** @return array<string, mixed> */
    public function open(string $code, string $verifier): array
    {
        return $this->tokens(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => self::back(), 'code_verifier' => $verifier]);
    }

    public function revoke(SoldlyAccount $account): void
    {
        $this->sender()->post($this->keys()['address'].'/api/v2/oauth/revoke', [...$this->who(), 'token' => $account->refresh, 'token_type_hint' => 'refresh_token']);
    }

    /**
     * @param  array<string, string|int>  $query
     * @return array<string, mixed>|null null when this home is not theirs to give any more
     */
    public function get(SoldlyAccount $account, string $path, array $query = []): ?array
    {
        return $this->ask($account, fn (PendingRequest $http): Response => $http->get($this->keys()['address']."/api/v2/{$path}", $query));
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>|null
     */
    public function post(SoldlyAccount $account, string $path, array $body, string $once): ?array
    {
        return $this->ask($account, fn (PendingRequest $http): Response => $http->withHeaders(['Idempotency-Key' => $once])->post($this->keys()['address']."/api/v2/{$path}", $body));
    }

    /** @return array<string, mixed>|null the news, or null when it is not from Soldly */
    public function news(string $body, string $signature): ?array
    {
        $secret = $this->credentials->for('soldly')['webhook_secret'] ?? '';

        if ($secret === '' || preg_match('/^t=(\d{1,12}),v1=([0-9a-f]{64})$/', $signature, $part) !== 1 || abs(now()->getTimestamp() - (int) $part[1]) > 300 || ! hash_equals(hash_hmac('sha256', "{$part[1]}.{$body}", $secret), $part[2])) {
            return null;
        }

        $news = json_decode($body, true);

        return is_array($news) ? $news : null;
    }

    /**
     * @param  Closure(PendingRequest): Response  $send
     * @return array<string, mixed>|null
     */
    private function ask(SoldlyAccount $account, Closure $send): ?array
    {
        $token = $this->token($account);

        for ($try = 0; ; $try++) {
            $answer = $this->reach(fn (): Response => $send($this->sender()->withToken($token)));
            $code = (string) $answer->json('code');

            // The hour can be up a little early. A new token is quiet, and nobody needs to know.
            if ($answer->status() === 401 && $code !== 'connection_revoked' && $try === 0) {
                $token = $this->token($account, $token);

                continue;
            }

            return match (true) {
                $answer->status() === 410 && $code === 'cursor_expired' => throw new SoldlyProblem(SoldlyProblem::EXPIRED),
                // A home that left the market answers 410, and still says its status.
                $answer->successful(), $answer->status() === 410 => (array) $answer->json(),
                $answer->status() === 404 => null,
                $code === 'connection_revoked' => throw new SoldlyProblem(SoldlyProblem::ENDED),
                $code === 'agency_paused' => throw new SoldlyProblem(SoldlyProblem::PAUSED),
                $answer->status() === 429 => throw new SoldlyProblem(SoldlyProblem::BUSY, wait: min(900, max(1, (int) $answer->header('Retry-After') ?: 60))),
                default => throw new SoldlyProblem(SoldlyProblem::DOWN, "Soldly answered {$answer->status()} {$code}"),
            };
        }
    }

    /** One at a time: a refresh token used twice makes Soldly end the whole connection. */
    private function token(SoldlyAccount $account, ?string $tooOld = null): string
    {
        return DB::transaction(function () use ($account, $tooOld): string {
            $now = SoldlyAccount::query()->lockForUpdate()->findOrFail($account->connection_id);

            if ($now->state === 'ended') {
                throw new SoldlyProblem(SoldlyProblem::ENDED);
            }

            if ($now->token !== $tooOld && $now->token_ends_at->gt(now()->addMinute())) {
                return $now->token;
            }

            $fresh = $this->tokens(['grant_type' => 'refresh_token', 'refresh_token' => $now->refresh]);
            $now->update(self::kept($fresh));

            return $now->token;
        });
    }

    /**
     * @param  array<string, mixed>  $answer
     * @return array{token: string, refresh: string, token_ends_at: CarbonInterface}
     */
    public static function kept(array $answer): array
    {
        return ['token' => (string) $answer['access_token'], 'refresh' => (string) $answer['refresh_token'], 'token_ends_at' => now()->addSeconds((int) ($answer['expires_in'] ?? 3600))];
    }

    /**
     * @param  array<string, string>  $body
     * @return array<string, mixed>
     */
    private function tokens(array $body): array
    {
        $answer = $this->reach(fn (): Response => $this->sender()->post($this->keys()['address'].'/api/v2/oauth/token', [...$this->who(), ...$body]));

        return match (true) {
            $answer->successful() && is_string($answer->json('access_token')) && is_string($answer->json('refresh_token')) => (array) $answer->json(),
            // Wrong keys are our own mistake, never a reason to tell an agency that it was disconnected.
            $answer->json('error') === 'invalid_grant' => throw new SoldlyProblem(SoldlyProblem::ENDED),
            $answer->status() === 429 => throw new SoldlyProblem(SoldlyProblem::BUSY, wait: min(900, max(1, (int) $answer->header('Retry-After') ?: 60))),
            default => throw new SoldlyProblem(SoldlyProblem::DOWN, "Soldly gave no token: {$answer->status()} ".mb_substr((string) $answer->json('error'), 0, 60)),
        };
    }

    /** @param Closure(): Response $send */
    private function reach(Closure $send): Response
    {
        try {
            return $send();
        } catch (ConnectionException) {
            throw new SoldlyProblem(SoldlyProblem::DOWN, 'Soldly did not answer.');
        }
    }

    private function sender(): PendingRequest
    {
        return Http::timeout(20)->connectTimeout(5)->withoutRedirecting()->acceptJson()->asJson();
    }

    /** @return array{client_id: string, client_secret: string} */
    private function who(): array
    {
        return ['client_id' => $this->keys()['client_id'], 'client_secret' => $this->keys()['client_secret']];
    }

    /** @return array<string, string> */
    private function keys(): array
    {
        $keys = $this->credentials->for('soldly') ?? throw new SoldlyProblem(SoldlyProblem::DOWN, 'Soldly is switched off under Integrations.');

        return [...$keys, 'address' => rtrim($keys['address'], '/')];
    }
}
