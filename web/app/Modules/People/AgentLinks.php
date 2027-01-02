<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Platform\Roles\Role;
use Closure;
use Illuminate\Support\Str;

/**
 * Three pages that show who an agent is: the register of the state, a large property site, and the website of the agency.
 * A person opens them before saying yes. The site itself never opens them.
 */
final class AgentLinks
{
    /** What is asked, in the order of the form. */
    public const FIELDS = ['register_link' => 'State register', 'portal_link' => 'Profile on realestate.com.au or Domain', 'website_link' => 'Page on the agency website'];

    /** Who keeps the register in each state, and where anyone can search it. */
    public const REGISTERS = [
        'VIC' => ['Business Licensing Authority, Consumer Affairs Victoria', 'https://www.consumer.vic.gov.au/businesses/licensed-businesses/estate-agents/public-register'],
        'NSW' => ['NSW Fair Trading', 'https://www.service.nsw.gov.au/transaction/check-real-estate-agent-licence'],
        'QLD' => ['Queensland Office of Fair Trading', 'https://www.business.qld.gov.au/industries/building-property-development/property/check-licence'],
        'WA' => ['WA Consumer Protection', 'https://www.consumerprotection.wa.gov.au/consumer-protection-licence-and-registration-search'],
        'SA' => ['SA Consumer and Business Services', 'https://www.sa.gov.au/topics/business-and-trade/licensing/licence-check'],
        'TAS' => ['Property Agents Board, Tasmania', 'https://cbos.tas.gov.au/topics/housing/buying-selling-property/real-estate-agents'],
        'ACT' => ['Access Canberra', 'https://www.accesscanberra.act.gov.au/business-and-work/real-estate-and-property/licensing-for-business-real-estate-and-stock-and-station-agents'],
        'NT' => ['Agents Licensing Board of the Northern Territory', 'https://nt.gov.au/industry/licences/property-and-business-agent-licensing'],
    ];

    private const PORTALS = ['realestate.com.au', 'domain.com.au'];

    /** The large property sites have no profiles for buyers agents. */
    public static function needsPortal(Role $role): bool
    {
        return $role->needsLicence() && $role !== Role::BuyersAgent;
    }

    /** @return array<string, list<mixed>> */
    public static function rules(Role $role): array
    {
        if (! $role->needsLicence()) {
            return array_map(fn (): array => ['exclude'], self::FIELDS);
        }

        $link = fn (Closure $fits, string $words): array => ['string', 'max:500', function (string $name, mixed $value, Closure $fail) use ($fits, $words): void {
            $host = self::host((string) $value);
            $host !== null && $fits($host, (string) $value) || $fail($words);
        }];

        return [
            'register_link' => ['required', ...$link(fn (string $host): bool => Str::endsWith($host, '.gov.au') || self::isAt($host, ['propertyagentsboard.com.au']), 'Use the page of the state register. Its address ends with .gov.au.')],
            'portal_link' => [self::needsPortal($role) ? 'required' : 'nullable', ...$link(fn (string $host, string $value): bool => self::isAt($host, self::PORTALS) && strlen(trim((string) parse_url($value, PHP_URL_PATH), '/')) > 2, 'Open your own profile on realestate.com.au or domain.com.au, and copy its address.')],
            'website_link' => ['required', ...$link(fn (string $host): bool => ! self::isAt($host, [...self::PORTALS, 'facebook.com', 'instagram.com', 'linkedin.com']) && ! Str::endsWith($host, '.gov.au'), 'Use the page on the website of your agency that shows you, such as https://www.youragency.com.au/team/your-name.')],
        ];
    }

    /** People leave out "https://". */
    public static function tidy(mixed $link): mixed
    {
        $link = is_string($link) ? trim($link) : $link;

        return is_string($link) && $link !== '' && preg_match('#^[a-z][a-z0-9+.-]*:#i', $link) !== 1 ? "https://{$link}" : $link;
    }

    /** @return list<array{key: string, label: string, url: string|null, host: string|null}> for the people who decide */
    public static function of(Check $check): array
    {
        return array_map(function (string $key, string $label) use ($check): array {
            $url = $check->getAttribute($key);
            $host = is_string($url) ? self::host($url) : null;

            // Looked at again here: a link that was saved in another way must never open something else.
            return ['key' => $key, 'label' => $label, 'url' => $host === null ? null : $url, 'host' => $host];
        }, array_keys(self::FIELDS), self::FIELDS);
    }

    /** The website in a link, or null when it is no normal public web address. */
    private static function host(string $link): ?string
    {
        $parts = parse_url($link);
        $host = strtolower((string) ($parts['host'] ?? ''));
        $isWeb = is_array($parts) && in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) && ! isset($parts['user']) && ! isset($parts['port']);

        return $isWeb && preg_match('/^([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,24}$/', $host) === 1 && preg_match('/[\s<>"\\\\]/', $link) !== 1 ? preg_replace('/^www\./', '', $host) : null;
    }

    /** @param list<string> $sites */
    private static function isAt(string $host, array $sites): bool
    {
        return array_any($sites, fn (string $site): bool => $host === $site || Str::endsWith($host, ".{$site}"));
    }
}
