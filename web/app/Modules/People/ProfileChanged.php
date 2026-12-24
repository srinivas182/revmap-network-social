<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Platform\Events\DomainEvent;

/** What the public sees of an agent or agency has changed. */
final readonly class ProfileChanged implements DomainEvent
{
    public function __construct(public ?int $userId, public ?int $agencyId) {}

    public static function name(): string
    {
        return 'people.profile-changed';
    }

    public function payload(): array
    {
        return ['user_id' => $this->userId, 'agency_id' => $this->agencyId];
    }
}
