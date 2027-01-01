<?php

declare(strict_types=1);

namespace App\Modules\Records;

use App\Models\User;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Notifier;
use App\Platform\Features\Features;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/** Thirty days before a warranty ends, while there is still time to use it. One message for all that end in the same month. */
final class Warranties extends Command
{
    public const DAYS = 30;

    protected $signature = 'records:warranties';

    protected $description = 'Tell owners which warranties end within 30 days';

    public function handle(Notifier $notifier, Features $features): int
    {
        $today = CarbonImmutable::now('Australia/Melbourne')->startOfDay();
        $until = $today->addDays(self::DAYS);
        // The owner types a month, so a warranty works until its last day.
        $soon = fn ($query) => $query->whereRaw("(date_trunc('month', warranty_until) + interval '1 month - 1 day')::date between ? and ?", [$today->toDateString(), $until->toDateString()]);

        Record::query()->whereHas('things', $soon)->with(['things' => $soon])->lazyById(200)->each(function (Record $record) use ($notifier, $features): void {
            $user = User::query()->whereNull('suspended_at')->find($record->user_id);

            // An agent who keeps a card for an owner hears nothing about it.
            if ($user === null || ! $features->enabled('module.records', $user) || Gift::query()->where('record_id', $record->id)->exists()) {
                return;
            }

            foreach ($record->things->groupBy(fn (Thing $one): string => (string) $one->warranty_until?->format('Y-m')) as $month => $things) {
                $names = $things->pluck('name')->unique()->take(4)->implode(', ');
                $day = CarbonImmutable::parse("{$month}-01")->endOfMonth()->format('j F');
                $notifier->tell($user, new Alert(AlertKind::Card, "card.warranty.{$record->id}.{$month}", $things->count() === 1 ? "The warranty of your {$names} ends soon" : "{$things->count()} warranties end soon", ($things->count() === 1 ? '' : "{$names}. ")."It works until {$day}. Is anything wrong with it? Call the maker before that day.", "/property-card/{$record->card_id}"));
            }
        });

        return self::SUCCESS;
    }
}
