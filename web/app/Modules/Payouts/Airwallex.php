<?php

declare(strict_types=1);

namespace App\Modules\Payouts;

use App\Modules\Integrations\Contracts\Credentials;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Talks to Airwallex, and only this. It decides nothing. */
final readonly class Airwallex
{
    private const LIVE = 'https://api.airwallex.com';

    private const DEMO = 'https://api.sandbox.airwallex.com';

    public function __construct(private Credentials $credentials) {}

    /**
     * The batch that has our number, or null when it never came to them.
     *
     * @return array<string, mixed>|null
     */
    public function find(string $requestId): ?array
    {
        foreach ($this->get('batch_transfers', ['request_id' => $requestId])['items'] ?? [] as $one) {
            if (($one['request_id'] ?? null) === $requestId) {
                return $one;
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    public function create(Batch $batch): array
    {
        return $this->post('batch_transfers/create', ['request_id' => $batch->request_id, 'name' => "SRE rewards {$batch->number()}", 'remarks' => "{$batch->people} payments"]);
    }

    /** @return array<string, mixed> */
    public function batch(string $id): array
    {
        return $this->get("batch_transfers/{$id}");
    }

    /** @param list<Withdrawal> $all  at most 100 */
    public function add(string $id, array $all): void
    {
        $this->post("batch_transfers/{$id}/add_items", ['items' => array_map(self::item(...), $all)]);
    }

    /** @return array<string, array<string, mixed>> by our own number */
    public function items(string $id): array
    {
        $found = [];
        $page = null;

        do {
            $answer = $this->get("batch_transfers/{$id}/items", ['page_size' => 50, ...($page === null ? [] : ['page' => $page])]);

            foreach ($answer['items'] ?? [] as $one) {
                $found[(string) $one['request_id']] = $one;
            }

            $next = ($answer['page_after'] ?? null) ?: null;
            [$page, $isMore] = [$next, $next !== null && $next !== $page && ($answer['items'] ?? []) !== []];
        } while ($isMore);

        return $found;
    }

    /** @param list<string> $items */
    public function take(string $id, array $items): void
    {
        $this->post("batch_transfers/{$id}/delete_items", ['item_ids' => $items]);
    }

    public function drop(string $id): void
    {
        $this->post("batch_transfers/{$id}/delete", []);
    }

    public function submit(string $id): void
    {
        $this->post("batch_transfers/{$id}/submit", []);
    }

    /** @return array<string, mixed> */
    public function transfer(string $id): array
    {
        return $this->get("transfers/{$id}");
    }

    /** @return array<string, mixed> */
    private static function item(Withdrawal $one): array
    {
        $to = $one->to;
        $names = explode(' ', $to['legal'], 2);

        return [
            'request_id' => $one->request_id, 'transfer_method' => 'LOCAL', 'source_currency' => 'AUD', 'transfer_currency' => 'AUD', 'transfer_amount' => round($one->net / 100, 2), 'fee_paid_by' => 'PAYER', 'reason' => 'other_services', 'reference' => "SRE {$one->number()}",
            'beneficiary' => [
                ...($to['kind'] === 'person' ? ['entity_type' => 'PERSONAL', 'first_name' => $names[0], 'last_name' => $names[1] ?? $names[0]] : ['entity_type' => 'COMPANY', 'company_name' => $to['legal']]),
                'address' => ['street_address' => $to['address']['street'], 'city' => $to['address']['suburb'], 'state' => $to['address']['state'], 'postcode' => $to['address']['postcode'], 'country_code' => 'AU'],
                'bank_details' => ['bank_country_code' => 'AU', 'account_currency' => 'AUD', 'account_name' => $to['name'], 'account_number' => $to['number'], 'account_routing_type1' => 'bsb', 'account_routing_value1' => $to['bsb'], 'local_clearing_system' => 'BANK_TRANSFER'],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function post(string $path, array $data): array
    {
        return $this->read($this->http()->post($path, $data === [] ? (object) [] : $data));
    }

    /**
     * @param  array<string, scalar>  $query
     * @return array<string, mixed>
     */
    private function get(string $path, array $query = []): array
    {
        return $this->read($this->http()->get($path, $query));
    }

    /** @return array<string, mixed> */
    private function read(Response $answer): array
    {
        if ($answer->status() === 401) {
            Cache::forget('airwallex.token');
        }

        // Too busy, signed out or broken: try the same step again later. Anything else is a real no.
        if ($answer->clientError() && ! in_array($answer->status(), [401, 408, 409, 425, 429], true)) {
            throw new Refused(mb_substr((string) ($answer->json('message') ?? "Airwallex answered {$answer->status()}."), 0, 400));
        }

        return (array) $answer->throw()->json();
    }

    private function http(): PendingRequest
    {
        $keys = $this->credentials->for('airwallex') ?? throw new RuntimeException('Airwallex is off.');
        $base = $keys['mode'] === 'Live' ? self::LIVE : self::DEMO;
        // The token lives half an hour. Another key or another mode never shares it.
        $token = Cache::remember('airwallex.token', 1200, fn (): array => ['for' => hash('sha256', implode('|', $keys)), 'token' => Crypt::encryptString($this->signIn($base, $keys))]);

        if ($token['for'] !== hash('sha256', implode('|', $keys))) {
            Cache::forget('airwallex.token');

            return $this->http();
        }

        return Http::baseUrl("{$base}/api/v1")->timeout(25)->connectTimeout(6)->withoutRedirecting()->acceptJson()->asJson()->withToken(Crypt::decryptString($token['token']));
    }

    /** @param array<string, string> $keys */
    private function signIn(string $base, array $keys): string
    {
        return (string) Http::timeout(15)->connectTimeout(6)->withoutRedirecting()->acceptJson()->withHeaders(['x-client-id' => $keys['client_id'], 'x-api-key' => $keys['api_key']])->post("{$base}/api/v1/authentication/login")->throw()->json('token');
    }
}
