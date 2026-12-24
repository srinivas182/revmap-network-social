<?php

declare(strict_types=1);

namespace App\Modules\People;

use Illuminate\Console\Command;

final class FollowLicences extends Command
{
    protected $signature = 'people:follow-licences';

    protected $description = 'Remind people before a licence ends, pause ended ones and delete old ID files';

    public function handle(Checks $checks, Documents $documents): int
    {
        $checks->followLicences();
        $documents->deleteOldId();

        return self::SUCCESS;
    }
}
