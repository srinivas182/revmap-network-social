<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

use App\Modules\Rewards\Contracts\BonusPlan;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Settings\Settings;

final readonly class Raise implements BonusPlan
{
    public function __construct(private Features $features, private Settings $settings) {}

    public function raise(int $net, int $gross, ?string $address, bool $isExtra = false, ?int $home = null): ?int
    {
        if ($this->features->audience('rewards.on') === Audience::Off) {
            return null;
        }

        $rule = RewardRule::query()->where(['status' => 'live', 'kind' => 'listing'])->whereIn('part', ['social', 'whole'])->orderBy('id')->get()->first(fn (RewardRule $one): bool => $one->read()->fits($address) && $one->read()->has(Who::Sharer));

        if ($rule === null) {
            return null;
        }

        $own = $home === null ? null : Source::query()->with('rule')->where(['kind' => 'listing', 'subject_id' => $home, 'rule_id' => $rule->id])->whereNotNull('terms')->latest('id')->first();
        $terms = $own?->read() ?? $rule->read();
        $terms = $isExtra ? $terms->raised() : $terms;

        return $terms->parts($net, (bool) $this->settings->get('rewards.with-gst') ? $gross : $net)[Who::Sharer->value] ?? 0;
    }

    public function whole(int $home): int
    {
        return $this->features->audience('rewards.on') === Audience::Off ? 0 : app(Engine::class)->bonusNow($home, true);
    }
}
