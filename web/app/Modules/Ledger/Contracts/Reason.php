<?php

declare(strict_types=1);

namespace App\Modules\Ledger\Contracts;

/** What some money in a wallet is for: which invoice, which part of it, and which level. */
final readonly class Reason
{
    public const INTRODUCTION = 'Introduction';

    public const MARKETING = 'Marketing';

    public const SELLER = 'SRB';

    public const TENANT = 'TRB';

    /**
     * @param  int  $level  1 is the person who brought them; 0 when there are no levels
     * @param  int  $share  in hundredths of a percent
     * @param  int  $of  what was divided, in cents
     * @param  int  $cents  the whole part of this member
     */
    public function __construct(public string $type, public int $level, public int $share, public int $of, public string $invoice, public int $cents) {}

    public function words(): string
    {
        $percent = rtrim(rtrim(number_format($this->share / 100, 2), '0'), '.').'%';

        return $this->type.($this->level > 0 ? ", level {$this->level}" : '').": {$percent} of $".number_format($this->of / 100, 2).($this->invoice === '' ? '' : ", invoice {$this->invoice}");
    }
}
