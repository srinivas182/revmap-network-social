<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

/** A folder on somebody else's FTP server. We only look and read. */
interface RemoteFolder
{
    /**
     * The XML files in it, oldest first.
     *
     * @return list<array{name: string, mark: string, at: int}>
     *
     * @throws FtpProblem
     */
    public function files(FtpLogin $login): array;

    /** @throws FtpProblem */
    public function read(FtpLogin $login, string $name): string;

    /** What proves the server is the same one as last time. Null for FTP and FTPS. */
    public function print(FtpLogin $login): ?string;
}
