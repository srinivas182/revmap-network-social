<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class ReviewsController
{
    public function __construct(private readonly Reviews $reviews) {}

    public function guest(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $input = $request->validate([...self::rules(), 'friends' => ['sometimes', 'boolean']], self::words());
        $trip = StayTrip::query()->where('guest_id', $user->id)->findOrFail($id);
        $this->reviews->write($trip, 'guest', (int) $input['stars'], $input['words'] ?? null);
        $trip->update(['shows_friends' => (bool) ($input['friends'] ?? false)]);

        return back()->with('message', 'Thank you. Everybody can read it when both of you wrote, or after '.Review::DAYS.' days.');
    }

    public function owner(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $input = $request->validate(self::rules(), self::words());
        $this->reviews->write(StayTrip::query()->whereHas('stay', fn ($stay) => $stay->where('user_id', $user->id))->findOrFail($id), 'owner', (int) $input['stars'], $input['words'] ?? null);

        return back()->with('message', 'Thank you. Only owners see it.');
    }

    /** One answer to each review, for everybody to read. */
    public function answer(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $input = $request->validate(['answer' => ['required', 'string', 'min:3', 'max:600']], ['answer.*' => 'Write an answer of up to 600 letters.']);
        $review = Review::open()->whereHas('trip.stay', fn ($stay) => $stay->where('user_id', $user->id))->findOrFail($id);
        abort_if($review->answer !== null, 409, 'You answered already.');
        $review->update(['answer' => trim($input['answer']), 'answered_at' => now()]);

        return back()->with('message', 'Your answer stands under the review.');
    }

    public function report(#[CurrentUser] User $user, Request $request, int $id): JsonResponse
    {
        $input = $request->validate(['why' => ['required', 'in:'.implode(',', array_keys(Review::WHY))], 'words' => ['nullable', 'string', 'max:1000']], ['why.*' => 'Choose what is wrong.']);
        $review = Review::open()->findOrFail($id);
        Report::query()->firstOrCreate(['review_id' => $review->id, 'user_id' => $user->id, 'done_at' => null], ['stay_id' => $review->stay_id, 'why' => $input['why'], 'words' => $input['words'] ?? null]);

        return new JsonResponse(['ok' => true]);
    }

    /** @return array<string, list<string>> */
    private static function rules(): array
    {
        return ['stars' => ['required', 'integer', 'between:1,5'], 'words' => ['nullable', 'string', 'max:1000']];
    }

    /** @return array<string, string> */
    private static function words(): array
    {
        return ['stars.*' => 'Choose one to five stars.', 'words.max' => 'Use 1,000 letters or fewer.'];
    }
}
