<?php

declare(strict_types=1);

namespace App\Modules\Records;

use App\Models\User;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Notifier;
use App\Modules\Sellers\Contracts\OwnerCards;
use App\Platform\Features\Features;
use Illuminate\Console\Command;

/** Once a year: is your Property Card still right? */
final class Yearly extends Command
{
    protected $signature = 'records:yearly';

    protected $description = 'Ask owners once a year if their Property Card is still right';

    public function handle(Notifier $notifier, OwnerCards $cards, Features $features): int
    {
        Record::query()->has('photos')->whereRaw('coalesce(reviewed_at, created_at) < ?', [now()->subYear()])->with(['rooms', 'things'])->lazyById(200)->each(function (Record $one) use ($notifier, $cards, $features): void {
            $user = User::query()->whereNull('suspended_at')->find($one->user_id);
            $card = $user === null || ! $features->enabled('module.records', $user) ? null : $cards->find($user, $one->card_id);

            if ($user === null || $card === null) {
                return;
            }

            $ends = $one->things->filter(fn (Thing $thing): bool => $thing->warranty_until?->isBetween(now(), now()->addMonths(3)) ?? false)->count();
            $since = ($one->reviewed_at ?? $one->created_at)->year;
            $notifier->tell($user, new Alert(AlertKind::Card, "card.year.{$one->id}.{$since}", 'Is your Property Card still right?', $card['address'].'. Anything new since last year? '.($ends > 0 ? "{$ends} ".($ends === 1 ? 'warranty ends' : 'warranties end').' soon.' : 'It takes two minutes.'), "/property-card/{$one->card_id}"));
        });

        return self::SUCCESS;
    }
}
