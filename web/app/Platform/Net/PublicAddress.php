<?php

declare(strict_types=1);

namespace App\Platform\Net;

use RuntimeException;

/** Finds where a name leads, and refuses anything inside our own network. Connect to what it returns, never to the name again. */
final class PublicAddress
{
    public static function of(string $host): string
    {
        $ip = filter_var($host, FILTER_VALIDATE_IP) !== false ? $host : gethostbyname($host);

        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            throw new RuntimeException('The address could not be found.');
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            throw new RefusedFile('This address is not allowed.');
        }

        return $ip;
    }
}
