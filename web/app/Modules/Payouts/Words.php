<?php

declare(strict_types=1);

namespace App\Modules\Payouts;

/** What a member signs. The exact words are kept with the signature, so a later change never changes what someone agreed to. */
final class Words
{
    public static function for(string $company, string $kind, bool $hasAbn, bool $gst, ?string $statement): string
    {
        return implode(' ', array_filter([
            'What I told here is true, and I tell Social Real Estate when it changes.',
            $statement === 'hobby' ? 'I share homes as a hobby or in private, not as a business, so I do not have to give an ABN.' : null,
            ! $hasAbn && $statement === null ? 'I have no ABN. Social Real Estate holds back tax from what I earn and sends it to the tax office.' : null,
            $gst ? "I am registered for GST. {$company} is registered for GST too. It makes the tax invoices for my rewards, and I do not make them myself. I tell {$company} when I am no longer registered, and {$company} tells me when it is not." : null,
            $kind !== 'person' ? 'I may sign for this organisation, and the bank account is in its name.' : 'The bank account is mine.',
        ]));
    }
}
