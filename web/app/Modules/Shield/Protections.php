<?php

declare(strict_types=1);

namespace App\Modules\Shield;

use App\Modules\Access\Contracts\TeamProtection;
use App\Modules\Integrations\Contracts\KeyAges;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Settings\Settings;

/** What protects the platform now, and what is still open. */
final readonly class Protections
{
    public function __construct(private Features $features, private Settings $settings, private Scanner $scanner, private KeyAges $keys, private TeamProtection $team, private MailNames $mail) {}

    /** @return list<array{label: string, ok: bool, words: string, href: string|null}> what is open comes first */
    public function all(): array
    {
        $on = fn (string $key): bool => $this->features->audience($key) !== Audience::Off;
        $team = $this->team->team();
        $strong = count(array_filter($team, fn (array $one): bool => $one['strong']));
        $files = $on('shield.files');
        $answers = $files && $this->scanner->answers();
        $old = array_filter($this->keys->ages(), fn (array $one): bool => $one['since']->lt(now()->subDays((int) $this->settings->get('shield.key-days'))));
        $names = array_filter(array_keys(BreachPlan::PEOPLE), fn (string $who): bool => (string) $this->settings->get("shield.{$who}") === '');
        $switch = '/admin/modules';
        $isLive = app()->isProduction();

        $letters = $this->mail->look();
        $stopped = array_filter(array_keys(Brakes::ALL), fn (string $key): bool => $this->settings->get("shield.stop-{$key}") === true);

        $all = [
            ['The team signs in with more than a password', $strong === count($team), "{$strong} of ".count($team).' people', null],
            ['Authenticator app and backup codes', $on('access.authenticator'), $on('access.authenticator') ? 'Members can use it' : 'Switched off', $switch],
            ['Was this you? Yes or No', $on('access.was-this-you'), $on('access.was-this-you') ? 'Asked for each new device' : 'Switched off. A plain email goes out', $switch],
            ['Leaked passwords are refused', $on('access.leaked-passwords'), $on('access.leaked-passwords') ? 'Each new password is checked' : 'Switched off', $switch],
            ['Machines that guess are slowed down', $on('access.puzzle'), $on('access.puzzle') ? 'After some wrong tries' : 'Switched off', $switch],
            ['Virus check on every file', $answers, $answers ? 'On, and it answers' : ($files ? 'On, but it does not answer. No file is accepted' : 'Switched off'), $files ? null : $switch],
            ['Tries are limited for each account', true, $this->settings->get('access.account-tries').' tries from everywhere together', $switch],
            ['The test code is off', ! config('access.test_code'), config('access.test_code') ? 'Test accounts sign in with 123456. Only for a test server' : 'Nobody can use 123456', null],
            ['Cloudflare stands in front', $this->settings->get('shield.cloudflare') === true, $this->settings->get('shield.cloudflare') === true ? 'Attacks stop before our server' : 'Not yet. Needs the real server', null],
            ['Every page is encrypted', str_starts_with((string) config('app.url'), 'https://'), str_starts_with((string) config('app.url'), 'https://') ? 'https only' : 'This address is not https', null],
            ['Nobody can send emails in our name', $letters['spf'] && $letters['dkim'] && $letters['dmarc'] === 'refuse', $letters['spf'] && $letters['dkim'] && $letters['dmarc'] === 'refuse' ? "{$letters['domain']} is protected" : "For {$letters['domain']} we miss: ".implode(', ', array_filter([$letters['spf'] ? null : 'SPF', $letters['dkim'] ? null : 'DKIM', $letters['dmarc'] === 'refuse' ? null : 'DMARC that refuses'])), '/admin/integrations/brevo'],
            ['No emergency stop is on', $stopped === [], $stopped === [] ? 'Everything runs' : count($stopped).' '.(count($stopped) === 1 ? 'part is' : 'parts are').' stopped for everyone', null],
            ['Errors show no details', ! config('app.debug'), config('app.debug') ? 'Debug is on. Never on a live server' : ($isLive ? 'Live server' : 'Debug is off'), null],
            ['Keys are changed on time', $old === [], $old === [] ? 'None is older than '.$this->settings->get('shield.key-days').' days' : implode(', ', array_column($old, 'name')).' '.(count($old) === 1 ? 'is' : 'are').' too old', '/admin/integrations'],
            ['The breach plan has names', $names === [], $names === [] ? '4 people know what to do' : count($names).' of 4 names are missing', '/admin/security/plan'],
        ];
        $list = array_map(fn (array $one): array => ['label' => $one[0], 'ok' => $one[1], 'words' => $one[2], 'href' => $one[1] ? null : $one[3]], $all);
        usort($list, fn (array $a, array $b): int => $a['ok'] <=> $b['ok']);

        return $list;
    }
}
