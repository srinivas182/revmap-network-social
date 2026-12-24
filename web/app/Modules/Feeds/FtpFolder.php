<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use App\Platform\Net\PublicAddress;
use App\Platform\Net\RefusedFile;
use Carbon\CarbonImmutable;
use Closure;
use CurlHandle;
use phpseclib3\Net\SFTP;
use Throwable;

/** Speaks FTP, FTPS and SFTP. One login serves the whole visit. */
final class FtpFolder implements RemoteFolder
{
    private const MOST_FILES = 20_000;

    private ?CurlHandle $curl = null;

    private ?SFTP $sftp = null;

    private ?string $address = null;

    /** @param Closure(string): string|null $find where a name leads; only a local try changes it */
    public function __construct(private readonly ?Closure $find = null) {}

    public function files(FtpLogin $login): array
    {
        $files = array_filter($login->way === 'sftp' ? $this->sftpFiles($login) : $this->ftpFiles($login), fn (array $one): bool => preg_match('/\.xml$/i', $one['name']) === 1 && mb_strlen($one['name']) <= 200);
        usort($files, fn (array $a, array $b): int => [$a['at'], $a['name']] <=> [$b['at'], $b['name']]);

        return $files;
    }

    public function read(FtpLogin $login, string $name): string
    {
        // A name comes from their server. It may never lead to another folder.
        if (preg_match('#[/\\\\\x00-\x1f]#', $name) === 1) {
            throw FtpProblem::folder();
        }

        if ($login->way === 'sftp') {
            $body = $this->sftp($login)->get($this->folder($login).$name, false, 0, Inbox::MOST_BYTES + 1);
        } else {
            $body = $this->ask($login, rawurlencode($name));
        }

        return is_string($body) && strlen($body) <= Inbox::MOST_BYTES ? $body : throw new FtpProblem('We could not read a file in this folder.', 'folder');
    }

    public function print(FtpLogin $login): ?string
    {
        return $login->way === 'sftp' ? hash('sha256', (string) $this->sftp($login)->getServerPublicHostKey()) : null;
    }

    /** @return list<array{name: string, mark: string, at: int}> */
    private function sftpFiles(FtpLogin $login): array
    {
        $list = $this->sftp($login)->rawlist($login->folder === '' ? '.' : $login->folder);

        if (! is_array($list)) {
            throw FtpProblem::folder();
        }

        $files = [];

        foreach (array_slice($list, 0, self::MOST_FILES, true) as $name => $one) {
            $facts = (array) $one;

            if (($facts['type'] ?? 1) === 1) {
                $files[] = ['name' => (string) $name, 'mark' => ($facts['size'] ?? 0).'-'.($facts['mtime'] ?? 0), 'at' => (int) ($facts['mtime'] ?? 0)];
            }
        }

        return $files;
    }

    private function sftp(FtpLogin $login): SFTP
    {
        if ($this->sftp !== null) {
            return $this->sftp;
        }

        $sftp = new SFTP($this->address($login), $login->port, 12);
        $sftp->setTimeout(25);

        try {
            $key = $sftp->getServerPublicHostKey();
        } catch (Throwable) {
            throw FtpProblem::silent();
        }

        if ($key === false) {
            throw FtpProblem::silent();
        }

        // Another key can mean another server is pretending. The password is not sent until a person has looked.
        if ($login->print !== null && ! hash_equals($login->print, hash('sha256', $key))) {
            throw new FtpProblem('The server has a new key. If your CRM or IT person changed the server, enter the details again.');
        }

        try {
            $isIn = $sftp->login($login->user, $login->password);
        } catch (Throwable) {
            throw FtpProblem::silent();
        }

        return $isIn ? $this->sftp = $sftp : throw FtpProblem::login();
    }

    /** @return list<array{name: string, mark: string, at: int}> */
    private function ftpFiles(FtpLogin $login): array
    {
        try {
            $list = $this->ask($login, '', 'MLSD');
            $isNew = true;
        } catch (FtpProblem $problem) {
            if ($problem->field !== 'folder') {
                throw $problem;
            }

            // An older server does not know that question.
            $list = $this->ask($login, '', 'LIST');
            $isNew = false;
        }

        $files = [];

        foreach (array_slice(preg_split('/\r?\n/', $list, flags: PREG_SPLIT_NO_EMPTY) ?: [], 0, self::MOST_FILES) as $line) {
            $one = $isNew ? self::newLine($line) : self::oldLine($line);

            if ($one !== null) {
                $files[] = $one;
            }
        }

        return $files;
    }

    /** @return array{name: string, mark: string, at: int}|null */
    public static function newLine(string $line): ?array
    {
        [$facts, $name] = array_pad(explode('; ', $line, 2), 2, '');
        $facts = str($facts)->lower()->explode(';')->mapWithKeys(fn (string $one): array => [strtok($one, '=') => substr((string) strstr($one, '='), 1)]);

        if ($facts->get('type') !== 'file' || $name === '') {
            return null;
        }

        $time = substr((string) $facts->get('modify'), 0, 14);

        return ['name' => $name, 'mark' => $facts->get('size', '0').'-'.$time, 'at' => strlen($time) === 14 ? (int) CarbonImmutable::createFromFormat('YmdHis', $time, 'UTC')?->getTimestamp() : 0];
    }

    /** @return array{name: string, mark: string, at: int}|null */
    public static function oldLine(string $line): ?array
    {
        if (preg_match('/^-\S+\s+\d+\s+\S+\s+\S+\s+(\d+)\s+(\w{3}\s+\d{1,2}\s+[\d:]{4,5})\s(.+)$/', $line, $found) !== 1 && preg_match('/^(?<time>\d\d-\d\d-\d{2,4}\s+\d\d:\d\d(?:AM|PM)?)\s+(?<size>\d+)\s(?<name>.+)$/i', $line, $found) !== 1) {
            return null;
        }

        [$size, $time, $name] = isset($found['size']) ? [$found['size'], preg_replace('/^(\d\d)-(\d\d)-(\d{2,4})/', '$1/$2/$3', $found['time']), $found['name']] : [$found[1], $found[2], $found[3]];
        $at = (int) strtotime($time.' UTC');

        // Without a year, a date that has not come yet is from last year.
        return ['name' => trim($name), 'mark' => "{$size}-".preg_replace('/\s+/', ' ', (string) $time), 'at' => $at > time() + 86_400 ? $at - 31_536_000 : $at];
    }

    private function ask(FtpLogin $login, string $file, ?string $question = null): string
    {
        $this->curl ??= curl_init() ?: throw FtpProblem::silent();
        $folder = implode('/', array_map(rawurlencode(...), explode('/', $this->folder($login))));
        $body = '';
        curl_reset($this->curl);
        curl_setopt_array($this->curl, [
            CURLOPT_URL => "ftp://{$login->host}:{$login->port}/{$folder}{$file}", CURLOPT_PROTOCOLS_STR => 'ftp', CURLOPT_PROXY => '',
            // The name is looked up once, checked, and never again. The second connection goes to the same place.
            CURLOPT_RESOLVE => ["{$login->host}:{$login->port}:{$this->address($login)}"], CURLOPT_FTP_SKIP_PASV_IP => true,
            CURLOPT_USERNAME => $login->user, CURLOPT_PASSWORD => $login->password, CURLOPT_CONNECTTIMEOUT => 12, CURLOPT_TIMEOUT => 40, CURLOPT_FTP_FILEMETHOD => CURLFTPMETHOD_SINGLECWD,
            CURLOPT_USE_SSL => $login->way === 'ftps' ? CURLUSESSL_ALL : CURLUSESSL_NONE,
            CURLOPT_WRITEFUNCTION => function (CurlHandle $curl, string $part) use (&$body): int {
                $body .= $part;

                return strlen($body) > Inbox::MOST_BYTES ? 0 : strlen($part);
            },
        ]);
        $question !== null && $question !== '' && curl_setopt($this->curl, CURLOPT_CUSTOMREQUEST, $question);
        curl_exec($this->curl);

        return match (curl_errno($this->curl)) {
            0 => $body,
            // Login refused. PHP has no names for most of these numbers.
            67 => throw FtpProblem::login(),
            // Curl gives these for a folder, a file or a question the server does not know.
            9, 19, 21, 78 => throw FtpProblem::folder(),
            64 => throw new FtpProblem('This server does not offer an encrypted connection. Choose FTP, or ask your CRM for SFTP.', 'way'),
            51, 60 => throw new FtpProblem('The security certificate of this server does not match its name. Use the exact server name your CRM gave you.'),
            default => throw FtpProblem::silent(),
        };
    }

    /** With a slash at the end, or empty for the first folder. */
    private function folder(FtpLogin $login): string
    {
        $folder = rtrim($login->folder, '/');

        return $folder === '' ? (str_starts_with($login->folder, '/') ? '/' : '') : $folder.'/';
    }

    private function address(FtpLogin $login): string
    {
        try {
            return $this->address ??= $this->find === null ? PublicAddress::of($login->host) : ($this->find)($login->host);
        } catch (RefusedFile) {
            throw new FtpProblem('This server is not allowed.');
        } catch (Throwable) {
            throw new FtpProblem('We could not find this server. Check its name.');
        }
    }
}
