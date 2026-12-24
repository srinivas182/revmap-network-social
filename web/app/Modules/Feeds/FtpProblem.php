<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use RuntimeException;

/** Something the agency can put right. The words are for them, and the field says where to look. */
final class FtpProblem extends RuntimeException
{
    public function __construct(string $words, public readonly string $field = 'host')
    {
        parent::__construct($words);
    }

    public static function login(): self
    {
        return new self('The server is there, but it refused the user name or password.', 'password');
    }

    public static function folder(): self
    {
        return new self('We could not open this folder. Check its name, or leave it empty.', 'folder');
    }

    public static function silent(): self
    {
        return new self('The server did not answer. Check the server, the port and the kind of connection.');
    }
}
