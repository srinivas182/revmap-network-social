<?php

declare(strict_types=1);

namespace App\Modules\Mailbox;

use Illuminate\Console\Command;

final class Clean extends Command
{
    protected $signature = 'mailbox:clean';

    protected $description = 'Empty old Trash, and drop mails that nobody has any more';

    public function handle(Letters $letters): int
    {
        $this->info("{$letters->clean()} gone.");

        return self::SUCCESS;
    }
}
