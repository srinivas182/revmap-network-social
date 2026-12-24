<?php

declare(strict_types=1);

namespace App\Modules\Backups;

use RuntimeException;

/**
 * Encrypts and opens large files piece by piece (XChaCha20-Poly1305). A changed,
 * shortened or reordered file is refused, not partly restored.
 */
final class Cipher
{
    private const HEADER = 'SREBK1';

    private const PIECE = 1_048_576;

    public function __construct(private readonly ?string $key) {}

    /**
     * @param  resource  $in
     * @param  resource  $out
     */
    public function encrypt($in, $out): void
    {
        [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($this->key());
        $this->write($out, self::HEADER.$header);

        $piece = $this->read($in, self::PIECE);

        do {
            $next = $this->read($in, self::PIECE);
            $last = $next === '';
            $this->write($out, sodium_crypto_secretstream_xchacha20poly1305_push($state, $piece, '', $last
                ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL
                : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE));
            $piece = $next;
        } while (! $last);
    }

    /**
     * @param  resource  $in
     * @param  resource  $out
     */
    public function decrypt($in, $out): void
    {
        $header = $this->read($in, strlen(self::HEADER) + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);

        if (! str_starts_with($header, self::HEADER)) {
            throw new RuntimeException('This is not a Social Real Estate backup.');
        }

        $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull(substr($header, strlen(self::HEADER)), $this->key());

        do {
            $piece = $this->read($in, self::PIECE + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES);
            $opened = $piece === '' ? false : sodium_crypto_secretstream_xchacha20poly1305_pull($state, $piece);

            if ($opened === false) {
                throw new RuntimeException('The backup is damaged, or the key is wrong.');
            }

            [$data, $tag] = $opened;
            $this->write($out, $data);
        } while ($tag !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL);

        if ($this->read($in, 1) !== '') {
            throw new RuntimeException('The backup has extra data at the end.');
        }
    }

    private function key(): string
    {
        $key = base64_decode((string) $this->key, true);

        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES) {
            throw new RuntimeException('BACKUP_KEY is missing or not valid. Run: php artisan platform:backup-key');
        }

        return $key;
    }

    /** @param resource $stream */
    private function read($stream, int $length): string
    {
        $data = '';

        while (strlen($data) < $length && ! feof($stream)) {
            $data .= (string) fread($stream, max(1, $length - strlen($data)));
        }

        return $data;
    }

    /** @param resource $stream */
    private function write($stream, string $data): void
    {
        for ($done = 0; $done < strlen($data); $done += $written) {
            $written = fwrite($stream, substr($data, $done));

            if ($written === false || $written === 0) {
                throw new RuntimeException('Could not write the backup file. The disk may be full.');
            }
        }
    }
}
