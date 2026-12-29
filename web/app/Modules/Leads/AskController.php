<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Models\User;
use App\Modules\Inbox\Contracts\Conversations;
use App\Platform\Settings\Settings;
use App\Platform\Support\PhoneNumber;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The form on a home, an agent's page and an advert. */
final class AskController
{
    public function __construct(private readonly AskTypes $types, private readonly Settings $settings) {}

    private function needsMember(?User $user): bool
    {
        return $user === null && $this->settings->get('leads.members-only') === true;
    }

    /** Who gets it, asked when the form opens, so the words are always the true ones. */
    public function show(#[CurrentUser] ?User $user, string $kind, int $id): JsonResponse
    {
        $target = Target::find($kind, $id) ?? abort(404);

        if ($this->needsMember($user)) {
            // They come back to the page they are on.
            $back = url()->previous('/');
            session()->put('url.intended', $back);

            return response()->json(['to' => $target->to, 'members' => true]);
        }

        return response()->json(['to' => $target->to, 'agreement' => $target->agreement(), 'types' => $this->types->of($kind), 'name' => $user?->name, 'email' => $user?->email, 'phone' => $user?->phone]);
    }

    public function store(#[CurrentUser] ?User $user, Request $request, Intake $intake, Conversations $talks, string $kind, int $id): JsonResponse
    {
        abort_if($this->needsMember($user), 403, 'Sign in first, then ask.');
        $target = Target::find($kind, $id) ?? abort(404);
        $types = array_column($this->types->of($kind), 'needsWords', 'key');
        $chosen = array_filter((array) $request->input('wants', []), is_string(...));
        // Most say enough by themselves. One that says nothing without words needs them.
        $needsWords = $chosen === [] || array_filter($chosen, fn (string $one): bool => $types[$one] ?? false) !== [];
        $input = $request->validate([
            'name' => ['required', 'string', 'max:80'], 'email' => ['nullable', 'required_without:phone', 'email:rfc,filter', 'max:190'], 'phone' => ['nullable', 'string', 'max:20', new PhoneNumber], 'message' => ['nullable', 'string', 'max:2000', Rule::requiredIf($needsWords)],
            'wants' => ['array', 'max:'.AskTypes::MOST], 'wants.*' => [Rule::in(array_keys($types))], 'agree' => ['accepted'], 'agreement' => ['required', Rule::in([$target->agreement()])],
        ], ['name.required' => 'Write your name.', 'email.required_without' => 'Give an email or a phone number.', 'message.required' => 'Write what you want to know.', 'agree.accepted' => 'Tick the box, so we may send it.', 'agreement.in' => 'Something changed on this page. Please open the form again.']);

        // People never see this box. A program that fills in every box does.
        if (filled($request->input('company_url'))) {
            return response()->json(['ok' => true]);
        }

        // Someone who is blocked gets the same answer as everyone, and nothing is sent.
        if ($talks->areApart($user?->id, $target->agent ?? $target->tell)) {
            return response()->json(['ok' => true, 'to' => $target->to, 'talk' => null]);
        }

        $lead = $intake->take($target, $input, $user);

        return response()->json(['ok' => true, 'to' => $target->to, 'talk' => $user === null ? null : $talks->ofLead($lead->id)]);
    }
}
