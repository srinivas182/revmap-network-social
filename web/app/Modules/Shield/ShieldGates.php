<?php

declare(strict_types=1);

namespace App\Modules\Shield;

use App\Platform\Launch\Gate;
use App\Platform\Launch\ProvidesGates;

final readonly class ShieldGates implements ProvidesGates
{
    public function __construct(private Protections $protections) {}

    public function gates(): array
    {
        $open = array_values(array_filter($this->protections->all(), fn (array $one): bool => ! $one['ok']));
        $names = array_filter($open, fn (array $one): bool => $one['label'] === 'The breach plan has names');
        $rest = array_filter($open, fn (array $one): bool => $one['label'] !== 'The breach plan has names');

        return [
            new Gate('protection', 'Every protection is on', $rest === [], $rest === [] ? 'All of them.' : count($rest).' still open: '.implode(', ', array_slice(array_column($rest, 'label'), 0, 3)).(count($rest) > 3 ? ' and more.' : '.'), 'MCS', '/admin/security', order: 40),
            new Gate('breach', 'Four people know what to do when details get out', $names === [], 'Who leads, who stops it, the lawyer, and who talks to people.', 'Wes', '/admin/security/plan', order: 41),
        ];
    }
}
