<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** An agency's own folder on SRE's FTP server. Its CRM sends files there, and we read them within a minute or two. */
final class Box
{
    public function __construct(private readonly Settings $settings) {}

    /** The name people type into their CRM. Empty until SRE has its FTP server. */
    public function host(): ?string
    {
        $host = $this->settings->get('feeds.server');

        return is_string($host) ? $host : null;
    }

    /** @return array{ftp: int, sftp: int} */
    public function ports(): array
    {
        return ['ftp' => (int) $this->settings->get('feeds.server-port'), 'sftp' => (int) $this->settings->get('feeds.server-sftp-port')];
    }

    public static function folder(Connection $connection): string
    {
        return config('feeds.folder')."/box/{$connection->id}";
    }

    /** @return string the new password. We keep only a mark of it, so this is the one time it can be shown. */
    public function open(Connection $connection): string
    {
        // No letters or numbers that look alike, because some people type it by hand.
        $password = implode('', array_map(fn (): string => 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789'[random_int(0, 53)], range(1, 20)));
        // The CRM sends to us now, so we stop looking at another server.
        $connection->update(['box_user' => $connection->box_user ?? Str::lower($connection->code), 'box_password' => Hash::make($password), 'ftp' => null, 'collect_problem' => null, 'collect_fails' => 0]);
        File::ensureDirectoryExists(self::folder($connection));

        return $password;
    }

    /** Finds the account that signs in. Both a wrong name and a wrong password take the same time. */
    public function enter(string $user, string $password): ?Connection
    {
        $connection = Connection::query()->where('box_user', Str::lower($user))->first();
        $fits = Hash::check($password, $connection->box_password ?? '$2y$12$C6UzMDM.H6dfI/f/IKcEeO7ZBpNhR1wq7M1f5VQ1cC3QfWQe6sX8e');

        if ($connection === null || ! $fits || ! $connection->is_on) {
            return null;
        }

        $connection->update(['box_login_at' => now()]);
        File::ensureDirectoryExists(self::folder($connection));

        return $connection;
    }
}
