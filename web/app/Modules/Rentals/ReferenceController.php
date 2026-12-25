<?php

declare(strict_types=1);

namespace App\Modules\Rentals;

use App\Models\User;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Notifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** For someone who knows the applicant. No account, no typing, and they see nothing but the name. */
final class ReferenceController
{
    public function show(string $token): Response
    {
        $one = Reference::query()->with('application')->where('token', $token)->first();
        $isOpen = $one !== null && $one->answered_at === null && $one->application->isOpen();
        $home = $isOpen && $one->kind === 'home' ? collect((array) ($one->application->form['homes'] ?? []))->firstWhere('email', $one->who['email']) : null;

        return Inertia::render('rentals/reference', ['state' => $one === null || (! $isOpen && $one->answered_at === null) ? 'over' : ($isOpen ? 'open' : 'done'), 'name' => $isOpen ? $one->application->name() : null, 'you' => $isOpen ? $one->who['name'] : null, 'home' => $home === null ? null : ['address' => $home['address'], 'from' => $home['from'], 'to' => $home['to'] ?? null], 'asks' => $isOpen ? array_map(fn (string $key, array $ask): array => ['key' => $key, 'ask' => $ask[0], 'answers' => $ask[1]], array_keys(Reference::ASKS[$one->kind]), Reference::ASKS[$one->kind]) : []]);
    }

    public function answer(Request $request, Notifier $notifier, OpenTimes $homes, string $token): RedirectResponse
    {
        $one = Reference::query()->with('application')->where('token', $token)->whereNull('answered_at')->firstOrFail();
        abort_unless($one->application->isOpen(), 410);
        $asks = Reference::ASKS[$one->kind];
        $input = $request->validate(array_combine(array_keys($asks), array_map(fn (array $ask): array => ['required', Rule::in($ask[1])], $asks)));
        $one->update(['answers' => $input, 'answered_at' => now()]);
        $home = $homes->home($one->application->listing_id);
        $agent = $home?->agentId === null ? null : User::query()->whereKey($home->agentId)->first();
        $agent !== null && $notifier->tell($agent, new Alert(AlertKind::Rent, "rent.{$one->application_id}.reference.{$one->id}", "{$one->who['name']} answered about {$one->application->name()}", null, "/applications/{$one->application_id}"));

        return back();
    }
}
