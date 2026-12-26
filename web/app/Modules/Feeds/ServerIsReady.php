<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use App\Platform\Settings\Settings;
use Illuminate\Console\Command;

/** Run by deploy/ftp-on.sh once the FTP server answers. From then on agencies can make their details. */
final class ServerIsReady extends Command
{
    protected $signature = 'feeds:server {name : Such as ftp.socialrealestate.ai} {ftp=21 : The port for FTP} {sftp=22 : The port for SFTP}';

    protected $description = 'Tell agencies the name and the ports of our FTP server';

    public function handle(Settings $settings): int
    {
        if (preg_match('/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/i', (string) $this->argument('name')) !== 1) {
            $this->error('That name is not valid.');

            return self::FAILURE;
        }

        foreach (['feeds.server-port' => $this->argument('ftp'), 'feeds.server-sftp-port' => $this->argument('sftp'), 'feeds.server' => $this->argument('name')] as $key => $value) {
            $settings->set($key, $value, 'The FTP server was switched on.');
        }

        $this->info('Agencies can now make their FTP details, under Integrations.');

        return self::SUCCESS;
    }
}
