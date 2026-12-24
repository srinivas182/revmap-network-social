<?php

declare(strict_types=1);

namespace App\Modules\Messages;

use App\Models\User;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Platform\Audit\Audit;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Every kind of email, as people get it, with made-up details. */
final class LettersController
{
    public function index(#[CurrentUser] User $user, Messenger $messenger): Response
    {
        return Inertia::render('messages/letters', ['letters' => array_map(fn (string $key, array $one): array => ['key' => $key, 'name' => $one[0], 'when' => $one[1], 'subject' => $one[2]->subject], array_keys(Samples::all()), Samples::all()), 'canEmail' => $messenger->canEmail(), 'email' => $user->email]);
    }

    /** The email itself, on a page of its own: just as it is sent. */
    public function show(string $key): HttpResponse
    {
        return response((new LetterMail(self::find($key)))->render());
    }

    public function send(#[CurrentUser] User $user, Messenger $messenger, Audit $audit, string $key): RedirectResponse
    {
        abort_unless($messenger->canEmail(), 422, 'Email is not on yet.');
        $messenger->email($user->email, self::find($key));
        $audit->record('messages.test-sent', "letter:{$key}");

        return back()->with('message', "Sent to {$user->email}.");
    }

    private static function find(string $key): Letter
    {
        return (Samples::all()[$key] ?? abort(404))[2];
    }
}
