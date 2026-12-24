<?php

declare(strict_types=1);

namespace App\Modules\Assistant\Contracts;

/** Everything AI can do for a person. Each has its own price in credits, set by Admin. */
enum Task: string
{
    case ListingDraft = 'listing-draft';
    case ListingImprove = 'listing-improve';

    public function label(): string
    {
        return match ($this) {
            self::ListingDraft => 'Draft a listing', self::ListingImprove => 'Improve a listing',
        };
    }

    public function usualCost(): int
    {
        return match ($this) {
            self::ListingDraft => 2, self::ListingImprove => 1,
        };
    }

    public function setting(): string
    {
        return "assistant.cost.{$this->value}";
    }
}
