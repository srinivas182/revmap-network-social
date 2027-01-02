<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Questions of people before they book: asked on the page of a stay, and answered by its owner. */
final class QuestionsController
{
    public function __construct(private readonly Questions $questions) {}

    public function ask(#[CurrentUser] ?User $user, Request $request, int $id): JsonResponse
    {
        $input = $request->validate([
            'words' => ['required', 'string', 'min:5', 'max:500'], 'name' => [Rule::requiredIf($user === null), 'nullable', 'string', 'max:80'], 'email' => [Rule::requiredIf($user === null), 'nullable', 'email:rfc,filter', 'max:190'], 'company_url' => ['nullable', 'string', 'max:200'],
        ], ['words.*' => 'Write your question, in up to 500 letters.', 'name.*' => 'We need your name.', 'email.*' => 'We need your email, so the answer can reach you.']);
        $stay = Stay::query()->with('user')->where('status', 'live')->findOrFail($id);
        abort_if($user !== null && $user->id === $stay->user_id, 422, 'This is your own home.');

        // Only a program fills the field that nobody sees. It hears the same answer.
        if (blank($input['company_url'] ?? null)) {
            $this->questions->ask($stay, $user, (string) ($input['name'] ?? ''), isset($input['email']) ? mb_strtolower((string) $input['email']) : null, trim((string) $input['words']));
        }

        return new JsonResponse(['ok' => true]);
    }

    public function index(#[CurrentUser] User $user): Response
    {
        $all = StayQuestion::query()->with(['stay.photos'])->whereNull('closed_at')->whereHas('stay', fn ($stay) => $stay->where('user_id', $user->id))->orderByRaw('answered_at is not null')->orderByDesc('id')->limit(200)->get();

        return Inertia::render('stays/questions', ['questions' => $all->map(fn (StayQuestion $one): array => [
            'id' => $one->id, 'name' => $one->firstName(), 'words' => $one->words, 'answer' => $one->answer, 'isOpen' => $one->is_open, 'at' => $one->created_at->toIso8601String(), 'stay' => $one->stay->name(), 'slug' => $one->stay->slug, 'photo' => $one->stay->photos->first()?->url('s'),
        ])->values()]);
    }

    public function answer(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $input = $request->validate(['answer' => ['required', 'string', 'min:2', 'max:1000'], 'isOpen' => ['required', 'boolean']], ['answer.*' => 'Write your answer.']);
        $one = $this->mine($user, $id);
        $isNew = $one->answered_at === null;
        $this->questions->answer($one, trim((string) $input['answer']), (bool) $input['isOpen']);

        return back()->with('message', $isNew ? "Sent to {$one->firstName()}." : 'Saved.');
    }

    /** Spam, or a question that needs no answer. */
    public function close(#[CurrentUser] User $user, int $id): RedirectResponse
    {
        $this->mine($user, $id)->update(['closed_at' => now(), 'is_open' => false]);

        return back()->with('message', 'Taken off your list.');
    }

    private function mine(User $user, int $id): StayQuestion
    {
        return StayQuestion::query()->with(['stay.user', 'user'])->whereHas('stay', fn ($stay) => $stay->where('user_id', $user->id))->findOrFail($id);
    }
}
