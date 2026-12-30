<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Platform\Answers\Asker;
use App\Platform\Answers\Fact;
use App\Platform\Answers\Found;
use App\Platform\Answers\ProvidesAnswers;
use App\Platform\Features\Features;
use App\Platform\Settings\Settings;
use Illuminate\Support\Str;

/** What it costs. The sums come from the price table, never from AI. */
final readonly class PriceAnswers implements ProvidesAnswers
{
    public function __construct(private PublicPrices $prices, private Features $features, private Settings $settings) {}

    public function about(): string
    {
        return 'prices';
    }

    public function look(string $question, Asker $asker): ?Found
    {
        $text = Str::lower($question);
        $has = fn (string $pattern): bool => preg_match("/\b({$pattern})\b/", $text) === 1;

        if (! $this->features->enabled('billing.on', $asker->user) || ! $has('cost|costs|price|prices|fee|fees|charge|charges|how much|pay|free|expensive|cheap') || $has('refund\w*|bond|asking price')) {
            return null;
        }

        $page = fn (string $title, string $words): Fact => new Fact($title, $words, '/prices');

        if ($has('crm|connect\w*|integration|eagle|rex|reapit|vaultre|soldly')) {
            return new Found('Connecting a CRM is free for every agency. You only pay for the package of a home.', 62, [$page('Prices', 'Connecting a CRM costs nothing.')]);
        }

        if ($has('search\w*|sav(e|ing)|join\w*|alerts?|enquir\w*|buyers?')) {
            return new Found('Searching, saving homes, alerts and writing to an agent are free.', 62, [$page('Prices', 'Searching is free.')]);
        }

        if ($has('ai|credits?')) {
            $lines = array_map(fn (array $one): string => "{$one['name']}: {$this->money($one['price'])}", array_filter($this->prices->packs(), fn (array $one): bool => $one['price'] !== null));

            return $lines === [] ? null : new Found('Each month starts with free AI credits. These are the packs for more.', 62, [$page('Prices', '')], array_values($lines));
        }

        if ($has('advert\w*|ads?|banner|promote')) {
            $postcode = preg_match('/\b(\d{4})\b/', $text, $match) === 1 ? $match[1] : '3220';
            $lines = array_map(fn (array $one): string => "{$one['name']}: {$this->money($one['price'])} for {$one['days']} days", array_filter($this->prices->spots($postcode), fn (array $one): bool => $one['price'] !== null));

            return $lines === [] ? null : new Found("An advert in {$postcode} costs this, with GST.", 62, [$page('Prices', '')], array_values($lines));
        }

        if ($has('relist\w*|unsold|withdraw\w*|again|not sell|not sold|another agent|new agent|change agents?|run out|expires?') && $has('list\w*|relist\w*|home|house|property|package|pay|agents?')) {
            $months = (int) $this->settings->get('billing.owner-months');

            return new Found("If you own the home and pay SRE yourself, your package is good for {$months} months from the day the home is listed. That is Seller Paid. Until the home is sold you can pause, list it again or change to another agent, at no new cost.", 66, [$page('Prices', '')], ['Agent Paid: when an agent pays, the package ends when the agent takes the home off the market.', 'A sold home needs a new package next time.']);
        }

        if (! $has('list\w*|sell\w*|package|packages|agents?|agency|rent out|you|fees?|sre')) {
            return null;
        }

        $rental = $has('rent|rental|lease|landlord|tenants?');
        $asked = $this->sum($text, $rental);
        $value = $asked ?? ($rental ? 650 : 750_000);
        $packages = array_values(array_filter($this->prices->packages($rental ? 650 : $value, $rental ? $value : 650), fn (array $one): bool => $one['rental'] === $rental));

        if ($packages === []) {
            return null;
        }

        return new Found(($asked === null ? 'For example, for ' : 'For ').($rental ? 'a home at $'.number_format($value).' a week' : 'a home at $'.number_format($value)).', with GST:', 62, [$page('Prices', '')],
            array_map(fn (array $one): string => "{$one['name']}: ".($one['full'] > $one['now'] ? "{$this->money($one['now'])} now, and at most {$this->money($one['full'])} in all" : "{$this->money($one['full'])}, paid once"), $packages), steps: [['kind' => 'link', 'label' => 'Type your own price', 'href' => '/prices']]);
    }

    /** A price in their own words, such as 850k, 1.2m or $620 a week. */
    private function sum(string $text, bool $rental): ?int
    {
        if (preg_match('/\$? ?(\d[\d,]*(?:\.\d+)?) ?(k|m|mil|million|thousand)?\b/', $text, $match) !== 1) {
            return null;
        }

        $value = (float) str_replace(',', '', $match[1]) * match ($match[2] ?? '') {
            'k', 'thousand' => 1000, 'm', 'mil', 'million' => 1_000_000, default => 1
        };

        return ($rental ? $value >= 50 && $value <= 20_000 : $value >= 10_000 && $value <= 100_000_000) ? (int) $value : null;
    }

    private function money(?int $cents): string
    {
        return '$'.number_format((int) $cents / 100, $cents % 100 === 0 ? 0 : 2);
    }
}
