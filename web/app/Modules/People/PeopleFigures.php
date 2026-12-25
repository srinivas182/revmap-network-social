<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Platform\Reports\Figure;
use App\Platform\Reports\Months;
use App\Platform\Reports\ProvidesFigures;
use App\Platform\Roles\Role;
use Illuminate\Support\Facades\DB;

final class PeopleFigures implements ProvidesFigures
{
    public function figures(array $months): array
    {
        $new = fn (array $roles): array => Months::of(DB::table('memberships')->whereIn('role', $roles), 'created_at', $months);

        return [
            new Figure('Growth', 'New people', Months::of(DB::table('users'), 'created_at', $months), 'Accounts', href: '/admin/people', isTotal: true),
            new Figure('Growth', 'New agencies', Months::of(DB::table('agencies'), 'created_at', $months), 'Accounts', href: '/admin/people'),
            new Figure('Growth', 'New agents', $new([Role::Agent->value, Role::BuyersAgent->value, Role::PropertyManager->value]), 'Accounts', href: '/admin/people'),
            new Figure('Growth', 'New sellers', $new([Role::Seller->value]), 'Accounts', href: '/admin/people'),
            new Figure('Growth', 'New Socialisers and groups', $new([Role::Socialiser->value, Role::Community->value]), 'Accounts', href: '/admin/people'),
        ];
    }

    public function checks(): array
    {
        return [];
    }
}
