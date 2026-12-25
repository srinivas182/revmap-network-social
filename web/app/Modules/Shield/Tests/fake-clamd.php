<?php

declare(strict_types=1);

// Stands in for ClamAV in the tests, with the same words on the line. It ends by itself.
$door = stream_socket_server($argv[1]) ?: exit(1);
$end = time() + 20;

while (time() < $end) {
    $line = @stream_socket_accept($door, 2);

    if ($line === false) {
        continue;
    }

    $read = function (int $most) use ($line): string {
        $all = '';

        while (strlen($all) < $most && ! feof($line)) {
            $all .= (string) fread($line, $most - strlen($all));
        }

        return $all;
    };

    $order = rtrim((string) stream_get_line($line, 32, "\0"));

    if ($order === 'zPING') {
        fwrite($line, "PONG\0");
    } elseif ($order === 'zINSTREAM') {
        $file = '';

        while (($size = unpack('N', str_pad($read(4), 4, "\0"))[1]) > 0) {
            $file .= $read($size);
        }

        fwrite($line, match (true) {
            strlen($file) > 2_000_000 => "INSTREAM size limit exceeded. ERROR\0",
            str_contains($file, 'EICAR-STANDARD-'.'ANTIVIRUS-TEST-FILE') => "stream: Eicar-Signature FOUND\0",
            default => "stream: OK\0",
        });
    }

    fclose($line);
}
