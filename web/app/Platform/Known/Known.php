<?php

declare(strict_types=1);

namespace App\Platform\Known;

use Carbon\CarbonImmutable;

/** Someone a member knows from their work on SRE, who may go into their address book. */
final readonly class Known
{
    /**
     * @param  string  $kind  such as buyer or seller
     * @param  string  $from  where they come from, in words
     * @param  CarbonImmutable|null  $until  when their details must go, because they came from a question that we do not keep for ever
     */
    public function __construct(public string $name, public ?string $email, public ?string $phone, public string $kind, public string $from, public ?CarbonImmutable $until = null) {}
}
