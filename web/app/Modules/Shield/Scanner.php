<?php

declare(strict_types=1);

namespace App\Modules\Shield;

/** Asks ClamAV, a virus check on our own server. No file goes to another company. */
final class Scanner
{
    private const SECONDS = 20;

    private const PIECE = 262_144;

    /** A harmless text that every virus check must find. In two pieces, so nobody's computer stops this file. */
    public static function sample(): string
    {
        return 'X5O!P%@AP[4\PZX54(P^)7CC)7}$EICAR-STANDARD-'.'ANTIVIRUS-TEST-FILE!$H+H*';
    }

    /**
     * @param  resource  $file
     * @return string|null the name of the virus, or null when the file is clean
     *
     * @throws NoAnswer
     */
    public function check($file): ?string
    {
        $line = @stream_socket_client('tcp://'.config('shield.scanner'), $code, $words, 3);

        if ($line === false) {
            throw new NoAnswer('The virus check cannot be reached.');
        }

        try {
            stream_set_timeout($line, self::SECONDS);
            fwrite($line, "zINSTREAM\0");

            while (! feof($file)) {
                $piece = (string) fread($file, self::PIECE);
                // It stops listening when a file is over its own limit.
                if ($piece !== '' && @fwrite($line, pack('N', strlen($piece)).$piece) === false) {
                    break;
                }
            }

            @fwrite($line, pack('N', 0));
            $answer = trim((string) stream_get_contents($line), "\0\n ");
        } finally {
            fclose($line);
        }

        return match (true) {
            str_ends_with($answer, ': OK') => null,
            preg_match('/^stream: (.+) FOUND$/', $answer, $found) === 1 => $found[1],
            default => throw new NoAnswer($answer === '' ? 'The virus check gave no answer.' : "The virus check said: {$answer}"),
        };
    }

    public function answers(): bool
    {
        $line = @stream_socket_client('tcp://'.config('shield.scanner'), $code, $words, 1);

        if ($line === false) {
            return false;
        }

        stream_set_timeout($line, 2);
        fwrite($line, "zPING\0");
        $answer = trim((string) fread($line, 16), "\0\n ");
        fclose($line);

        return $answer === 'PONG';
    }
}
