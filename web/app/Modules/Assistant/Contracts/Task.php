<?php

declare(strict_types=1);

namespace App\Modules\Assistant\Contracts;

/** Everything AI can do for a person. Each has its own price in credits, set by Admin. */
enum Task: string
{
    case ListingDraft = 'listing-draft';
    case ListingImprove = 'listing-improve';
    case ProfileDraft = 'profile-draft';
    case ProfileImprove = 'profile-improve';
    case AdvertDraft = 'advert-draft';
    case AdvertImprove = 'advert-improve';
    case LeadReply = 'lead-reply';
    case LeadSummary = 'lead-summary';
    case TeamNotes = 'team-notes';
    case VisitNote = 'visit-note';
    case Search = 'search';
    case SupportReply = 'support-reply';

    public function label(): string
    {
        return match ($this) {
            self::ListingDraft => 'Draft a listing', self::ListingImprove => 'Improve a listing', self::ProfileDraft => 'Draft a public page', self::ProfileImprove => 'Improve a public page', self::AdvertDraft => 'Draft an advert', self::AdvertImprove => 'Improve an advert', self::LeadReply => 'Draft an answer', self::LeadSummary => 'Sum up a lead', self::TeamNotes => 'Draft notes for a team meeting', self::VisitNote => 'Draft a thank-you after a visit', self::Search => 'Plain-word search', self::SupportReply => 'Draft a help answer',
        };
    }

    public function usualCost(): int
    {
        return match ($this) {
            self::ListingDraft, self::TeamNotes => 2, self::ListingImprove => 1, self::ProfileDraft, self::ProfileImprove, self::AdvertDraft, self::AdvertImprove, self::LeadReply, self::LeadSummary, self::VisitNote => 1, self::Search, self::SupportReply => 0,
        };
    }

    /** SRE pays for these, so they never appear on a credits page. */
    public function isFree(): bool
    {
        return $this === self::Search || $this === self::SupportReply;
    }

    /** @return list<self> */
    public static function paid(): array
    {
        return array_values(array_filter(self::cases(), fn (self $one): bool => ! $one->isFree()));
    }

    public function setting(): string
    {
        return "assistant.cost.{$this->value}";
    }
}
