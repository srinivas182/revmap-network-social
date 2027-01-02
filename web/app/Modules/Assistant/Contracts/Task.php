<?php

declare(strict_types=1);

namespace App\Modules\Assistant\Contracts;

/** Everything AI can do for a person. Each has its own price in credits, set by Admin. */
enum Task: string
{
    case ListingDraft = 'listing-draft';
    case ListingPhotos = 'listing-photos';
    case ListingImprove = 'listing-improve';
    case ProfileDraft = 'profile-draft';
    case ProfileImprove = 'profile-improve';
    case AdvertDraft = 'advert-draft';
    case AdvertImprove = 'advert-improve';
    case LeadReply = 'lead-reply';
    case LeadSummary = 'lead-summary';
    case TeamNotes = 'team-notes';
    case VisitNote = 'visit-note';
    case CallPrep = 'call-prep';
    case HomeSummary = 'home-summary';
    case PostDraft = 'post-draft';
    case Helper = 'helper';
    case TaskSteps = 'task-steps';
    case AdvertSite = 'advert-site';
    case DeskSummary = 'desk-summary';
    case Search = 'search';
    case Ask = 'ask';
    case AskAnything = 'ask-anything';
    case Act = 'act';
    case SupportReply = 'support-reply';
    case SameIdea = 'same-idea';
    case EmailDraft = 'email-draft';
    case FlowDraft = 'flow-draft';
    case HomeTalk = 'home-talk';
    case LabelRead = 'label-read';
    case PhotoRooms = 'photo-rooms';
    case AbnLook = 'abn-look';

    public function label(): string
    {
        return match ($this) {
            self::ListingDraft => 'Draft a listing', self::ListingPhotos => 'Draft a listing with its photos', self::ListingImprove => 'Improve a listing', self::ProfileDraft => 'Draft a public page', self::ProfileImprove => 'Improve a public page', self::AdvertDraft => 'Draft an advert', self::AdvertImprove => 'Improve an advert', self::LeadReply => 'Draft an answer', self::LeadSummary => 'Sum up a lead', self::TeamNotes => 'Draft notes for a team meeting', self::VisitNote => 'Draft a thank-you after a visit', self::CallPrep => 'Prepare a call', self::HomeSummary => 'Sum up a home', self::PostDraft => 'Draft a post', self::Helper => 'My helper', self::TaskSteps => 'Split a task into steps', self::AdvertSite => 'Draft an advert from a website', self::DeskSummary => 'Summary for SRE', self::Search => 'Plain-word search', self::Ask => 'Ask SRE', self::AskAnything => 'Ask SRE, any question', self::Act => 'Ask SRE does tasks', self::SupportReply => 'Draft a help answer', self::SameIdea => 'Find the same idea', self::EmailDraft => 'Draft an email for SRE', self::FlowDraft => 'Build a workflow', self::HomeTalk => 'Fill in a home by talking', self::LabelRead => 'Read the label of an appliance', self::PhotoRooms => 'Name the rooms on photos', self::AbnLook => 'Search the web for an ABN',
        };
    }

    public function usualCost(): int
    {
        return match ($this) {
            self::ListingPhotos => 5, self::ListingDraft, self::TeamNotes => 2, self::ListingImprove => 1, self::ProfileDraft, self::ProfileImprove, self::AdvertDraft, self::AdvertImprove, self::LeadReply, self::LeadSummary, self::VisitNote, self::CallPrep, self::HomeSummary, self::PostDraft, self::Helper, self::TaskSteps, self::FlowDraft, self::AdvertSite => 1, self::DeskSummary, self::Search, self::SupportReply, self::Ask, self::AskAnything, self::Act, self::SameIdea, self::EmailDraft, self::HomeTalk, self::LabelRead, self::PhotoRooms, self::AbnLook => 0,
        };
    }

    /** SRE pays for these, so they never appear on a credits page. */
    public function isFree(): bool
    {
        return in_array($this, [self::DeskSummary, self::Search, self::SupportReply, self::Ask, self::AskAnything, self::Act, self::SameIdea, self::EmailDraft, self::HomeTalk, self::LabelRead, self::PhotoRooms, self::AbnLook], true);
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
