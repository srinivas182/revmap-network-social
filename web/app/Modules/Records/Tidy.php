<?php

declare(strict_types=1);

namespace App\Modules\Records;

use App\Modules\Sellers\Contracts\OwnerCards;
use Illuminate\Console\Command;

/** Photos of a home never lie here without the yes of its owner for long. */
final class Tidy extends Command
{
    protected $signature = 'records:tidy';

    protected $description = 'Delete Property Cards that an owner never took';

    public function handle(OwnerCards $cards): int
    {
        Gift::query()->with(['record', 'agent'])->where('created_at', '<', now()->subDays(Gift::DAYS))->lazyById()->each(fn (Gift $one) => $cards->remove($one->agent, $one->record->card_id));
        Arrival::query()->where('ends_at', '<', now())->lazyById()->each(fn (Arrival $one) => $one->delete());

        return self::SUCCESS;
    }
}
