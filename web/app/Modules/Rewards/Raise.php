<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

use App\Modules\Rewards\Contracts\BonusPlan;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;

final readonly class Raise implements BonusPlan
{
    public function __construct(private Features $features) {}

    public function raise(int $cents, ?string $address): ?int
    {
        if ($this->features->audience('rewards.on') === Audience::Off) {
            return null;
        }

        $rule = RewardRule::query()->where(['status' => 'live', 'kind' => 'listing'])->whereIn('part', ['social', 'whole'])->orderBy('id')->get()->first(fn (RewardRule $one): bool => $one->read()->fits($address) && $one->read()->has(Who::Sharer));

        return $rule === null ? null : intdiv($cents * ($rule->read()->shares[Who::Sharer->value] ?? 0), 10_000);
    }
}
