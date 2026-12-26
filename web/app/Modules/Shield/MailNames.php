<?php

declare(strict_types=1);

namespace App\Modules\Shield;

use App\Platform\Settings\Settings;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Whether a stranger can send emails that look like ours. Three lines in the address book of our domain stop that:
 * SPF names who may send, DKIM signs each email, and DMARC tells every mailbox to refuse the rest.
 */
final readonly class MailNames
{
    /** Brevo signs with these. */
    private const SIGNERS = ['mail', 'brevo1', 'brevo2', 'brevo'];

    /** @param (Closure(string): list<string>)|null $ask what a name says, for a test */
    public function __construct(private Settings $settings, private ?Closure $ask = null) {}

    /** @return array{domain: string, spf: bool, dkim: bool, dmarc: 'refuse'|'look'|null} */
    public function look(): array
    {
        $domain = Str::lower(Str::after((string) $this->settings->get('messages.sender-email'), '@'));

        return Cache::remember("shield.mail.{$domain}", now()->addHours(6), function () use ($domain): array {
            $spf = array_filter($this->lines($domain), fn (string $one): bool => str_starts_with(Str::lower($one), 'v=spf1'));
            $rule = Str::lower(implode(' ', array_filter($this->lines("_dmarc.{$domain}"), fn (string $one): bool => str_starts_with(Str::lower($one), 'v=dmarc1'))));

            return [
                'domain' => $domain, 'spf' => $spf !== [], 'dkim' => array_filter(self::SIGNERS, fn (string $one): bool => $this->lines("{$one}._domainkey.{$domain}") !== []) !== [],
                'dmarc' => $rule === '' ? null : (preg_match('/\bp=(reject|quarantine)\b/', $rule) === 1 ? 'refuse' : 'look'),
            ];
        });
    }

    /** @return list<string> */
    private function lines(string $name): array
    {
        if ($this->ask !== null) {
            return ($this->ask)($name);
        }

        $found = rescue(fn () => @dns_get_record($name, DNS_TXT), [], false);

        return is_array($found) ? array_values(array_filter(array_map(fn (array $one): string => (string) ($one['txt'] ?? ''), $found))) : [];
    }
}
