<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Platform\Find\Found;
use App\Platform\Find\ProvidesFinds;
use App\Platform\Roles\StaffArea;
use Illuminate\Database\Eloquent\Builder;

final readonly class BillingFinds implements ProvidesFinds
{
    public function label(): string
    {
        return 'Invoices';
    }

    public function area(): StaffArea
    {
        return StaffArea::Money;
    }

    public function find(string $words, int $most): array
    {
        $like = '%'.addcslashes($words, '%_\\').'%';

        return array_values(Bill::query()->with(['payer', 'user:id,name'])->whereNotNull('number')->where(fn (Builder $any) => $any->whereLike('number', $like)
            ->orWhereHas('payer', fn ($payer) => $payer->whereLike('name', $like)->orWhereLike('email', $like))->orWhereHas('user', fn ($user) => $user->whereLike('name', $like)->orWhereLike('email', $like)))
            ->latest('id')->limit($most)->get()->map(fn (Bill $one): Found => new Found((string) $one->number, ($one->user->name ?? $one->payer->name).' · $'.number_format($one->total / 100, 2), '/admin/invoices?search='.rawurlencode((string) $one->number)))->all());
    }
}
