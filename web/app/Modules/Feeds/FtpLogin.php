<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use SensitiveParameter;

final readonly class FtpLogin
{
    public const WAYS = ['ftp' => 21, 'ftps' => 21, 'sftp' => 22];

    /**
     * @param  string  $way  ftp, ftps (encrypted FTP) or sftp
     * @param  string|null  $print  the server's own key, as we first saw it
     */
    public function __construct(public string $way, public string $host, public int $port, public string $user, #[SensitiveParameter] public string $password, public string $folder = '', public ?string $print = null) {}

    /** @param array{way: string, host: string, port: int, user: string, password: string, folder: string, print: string|null} $saved */
    public static function from(#[SensitiveParameter] array $saved): self
    {
        return new self(...$saved);
    }

    /** @return array{way: string, host: string, port: int, user: string, password: string, folder: string, print: string|null} */
    public function toArray(?string $print = null): array
    {
        return ['way' => $this->way, 'host' => $this->host, 'port' => $this->port, 'user' => $this->user, 'password' => $this->password, 'folder' => $this->folder, 'print' => $print ?? $this->print];
    }
}
