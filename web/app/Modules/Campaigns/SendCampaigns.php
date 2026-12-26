<?php

declare(strict_types=1);

namespace App\Modules\Campaigns;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

final class SendCampaigns extends Command
{
    protected $signature = 'campaigns:send';

    protected $description = 'Write to everyone for whom a campaign fits today';

    public function handle(Sender $sender): int
    {
        $this->info($sender->run(CarbonImmutable::now()).' sent.');

        return self::SUCCESS;
    }
}
