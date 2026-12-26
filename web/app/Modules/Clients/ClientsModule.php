<?php

declare(strict_types=1);

namespace App\Modules\Clients;

use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Settings\SettingDefinition;
use Illuminate\Console\Scheduling\Schedule;

final class ClientsModule extends Module
{
    public function key(): string
    {
        return 'clients';
    }

    public function name(): string
    {
        return 'Buyers agents and clients';
    }

    public function description(): string
    {
        return 'A buyers agent keeps what each client looks for, sees homes that fit, and shares a list that only this client reads.';
    }

    public function settings(): array
    {
        return [new SettingDefinition('clients.needs-paper', 'A client says yes to the agreement before the agent shares homes', 'The agent adds their own agreement as a PDF. SRE writes no contract.', 'boolean', true)];
    }

    public function menuFor(RoleContext $role): array
    {
        return match (true) {
            $role->role === Role::BuyersAgent => [new MenuItem('My clients', '/clients', 'clients', 11)],
            $role->role !== Role::Admin && auth()->id() !== null && Brief::query()->where('user_id', auth()->id())->exists() => [new MenuItem('My search', '/my-search', 'clients', 11)],
            default => [],
        };
    }

    public function listeners(): array
    {
        return ['account.erased' => [OnAccountErased::class]];
    }

    public function commands(): array
    {
        return [ClientsClock::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('clients:clock')->dailyAt('07:35')->timezone('Australia/Melbourne')->onOneServer();
    }

    public function today(): string
    {
        return ClientsToday::class;
    }

    public function samples(): string
    {
        return ClientsSamples::class;
    }

    public function known(): string
    {
        return KnownClients::class;
    }
}
