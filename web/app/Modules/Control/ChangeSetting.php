<?php

declare(strict_types=1);

namespace App\Modules\Control;

use App\Models\User;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Settings\Settings;
use App\Platform\Work\SensitiveChange;

final class ChangeSetting implements SensitiveChange
{
    public function __construct(private readonly Settings $settings, private readonly Features $features) {}

    public function apply(array $data, User $asker): string
    {
        if (isset($data['switch'])) {
            $this->features->change((string) $data['switch'], Audience::from((string) $data['audience']), "{$asker->name}: {$data['reason']}");

            return 'The switch is changed.';
        }

        $this->settings->set((string) $data['key'], $data['value'], "{$asker->name}: {$data['reason']}");

        return $this->settings->definition((string) $data['key'])->label.' is changed.';
    }
}
