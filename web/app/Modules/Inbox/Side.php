<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

enum Side: string
{
    case Asker = 'asker';
    case Agent = 'agent';
    // The seller of the home reads along, and cannot write.
    case Owner = 'owner';
    case Support = 'support';
    // A line that the platform writes itself.
    case Event = 'event';
    // Only SRE sees it.
    case Note = 'note';
}
