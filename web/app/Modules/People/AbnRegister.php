<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Modules\Integrations\Contracts\Credentials;
use App\Modules\People\Contracts\BusinessRegister;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/** Asks the Australian Business Register about an ABN. */
final class AbnRegister implements BusinessRegister
{
    public function __construct(private readonly Credentials $credentials) {}

    public function tidy(string $abn): ?string
    {
        return Abn::tidy($abn);
    }

    /**
     * Null when the register is switched off or not answering. A person at SRE
     * then checks it by hand, so nobody is stuck.
     *
     * @return array{found: bool, active: bool, name: string|null, type: string|null, state: string|null, gst: bool}|null
     */
    public function look(string $abn): ?array
    {
        $keys = $this->credentials->for('abn-lookup');

        if ($keys === null) {
            return null;
        }

        return Cache::remember("abn:{$abn}", now()->addHours(12), fn (): ?array => rescue(fn (): array => $this->ask($abn, $keys['guid'])));
    }

    /** @return array{found: bool, active: bool, name: string|null, type: string|null, state: string|null, gst: bool} */
    private function ask(string $abn, string $guid): array
    {
        $body = Http::timeout(8)->get('https://abr.business.gov.au/json/AbnDetails.aspx', ['abn' => $abn, 'guid' => $guid])->throw()->body();
        $data = json_decode((string) preg_replace('/^[^(]*\(|\)\s*;?\s*$/', '', $body), true, flags: JSON_THROW_ON_ERROR);

        return [
            'found' => ($data['Abn'] ?? '') !== '',
            'active' => ($data['AbnStatus'] ?? '') === 'Active',
            'name' => ($data['EntityName'] ?? '') ?: ($data['BusinessName'][0] ?? null),
            'type' => ($data['EntityTypeName'] ?? '') ?: null,
            'state' => ($data['AddressState'] ?? '') ?: null,
            'gst' => ($data['Gst'] ?? '') !== '',
        ];
    }
}
