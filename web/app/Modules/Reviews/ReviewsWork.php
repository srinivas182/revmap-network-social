<?php

declare(strict_types=1);

namespace App\Modules\Reviews;

use App\Platform\Roles\StaffArea;
use App\Platform\Settings\Settings;
use App\Platform\Work\ProvidesWork;
use App\Platform\Work\WorkItem;

final readonly class ReviewsWork implements ProvidesWork
{
    public function __construct(private Settings $settings) {}

    public function waiting(): array
    {
        $hours = (int) $this->settings->get('reviews.hours');
        $waits = Review::query()->with('agent')->where(fn ($some) => $some->where('status', 'waiting')->orWhere('reply_waits', true))->orderBy('id')->limit(100)->get();
        $told = Complaint::query()->with('review.agent')->where('status', 'open')->orderBy('id')->limit(100)->get()->unique('review_id');

        return [
            ...array_values($waits->map(fn (Review $one): WorkItem => new WorkItem("review.{$one->id}", StaffArea::Support, 'Review', "{$one->name} about {$one->agent->name}", $one->why ?? 'The answer of the agent needs a look.', "/admin/reviews?open={$one->id}", $one->changed_at ?? $one->replied_at ?? $one->created_at, $hours, $one->person_id))->all()),
            ...array_values($told->map(fn (Complaint $one): WorkItem => new WorkItem("review-complaint.{$one->id}", StaffArea::Support, 'Complaint about a review', "{$one->review->name} about {$one->review->agent->name}", Complaint::REASONS[$one->reason] ?? $one->reason, "/admin/reviews?open={$one->review_id}", $one->created_at, $hours, $one->user_id))->all()),
        ];
    }
}
