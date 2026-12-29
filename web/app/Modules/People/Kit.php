<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Platform\Roles\Permission;
use App\Platform\Roles\Role;
use Illuminate\Database\Eloquent\Model;

/**
 * A ready-made set of rights. An agency keeps its own, and SRE keeps those without an agency.
 *
 * @property int $id
 * @property int|null $agency_id
 * @property string $name
 * @property array{role?: string, rights: list<string>} $gives
 */
final class Kit extends Model
{
    protected $table = 'team_kits';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['gives' => 'array'];
    }

    /** @return list<array{key: string, name: string, words: string, role: string, rights: list<string>, own: bool}> */
    public static function forAgency(int $agencyId): array
    {
        $ready = [
            ['agent', 'Agent', 'Sells or lets homes', 'agent', array_column(Permission::usual(Role::Agent), 'value')],
            ['manager', 'Property manager', 'Looks after rentals', 'property-manager', array_column(Permission::usual(Role::PropertyManager), 'value')],
            ['office', 'Office manager', 'Runs the office', 'staff', array_column(Permission::cases(), 'value')],
            ['assistant', 'Sales assistant', 'Homes, visits and messages', 'staff', ['listings', 'inspections', 'messages']],
            ['desk', 'Leads desk', 'Answers and shares leads', 'staff', ['leads', 'messages', 'inspections']],
            ['accounts', 'Accounts', 'Invoices and reports', 'staff', ['billing', 'reports']],
            ['marketing', 'Marketing', 'Listings and numbers', 'staff', ['listings', 'reports']],
        ];

        return [...array_map(fn (array $one): array => ['key' => $one[0], 'name' => $one[1], 'words' => $one[2], 'role' => $one[3], 'rights' => $one[4], 'own' => false], $ready), ...self::own($agencyId, 'staff')];
    }

    /** @return list<array{key: string, name: string, words: string, role: string, rights: list<string>, own: bool}> */
    public static function forStaff(): array
    {
        $ready = [
            ['help', 'Support', 'Answers people', ['people', 'support', 'ideas', 'assistant']], ['homes', 'Listings checker', 'Approvals, homes and feeds', ['approvals', 'listings', 'feeds']], ['money', 'Money', 'Bills, refunds and gifts', ['money', 'adverts']],
            ['pages', 'Content', 'Pages, news and adverts', ['pages', 'adverts', 'ideas']], ['tech', 'Technical', 'Connections, health and backups', ['integrations', 'switches', 'health', 'backups', 'activity']],
        ];

        return [...array_map(fn (array $one): array => ['key' => $one[0], 'name' => $one[1], 'words' => $one[2], 'role' => 'sre', 'rights' => $one[3], 'own' => false], $ready), ...self::own(null, 'sre')];
    }

    /** @return list<array{key: string, name: string, words: string, role: string, rights: list<string>, own: bool}> */
    private static function own(?int $agencyId, string $role): array
    {
        return array_values(self::query()->where('agency_id', $agencyId)->orderBy('name')->get()->map(fn (Kit $one): array => ['key' => "own-{$one->id}", 'name' => $one->name, 'words' => 'Made by your team', 'role' => $one->gives['role'] ?? $role, 'rights' => $one->gives['rights'], 'own' => true])->all());
    }
}
