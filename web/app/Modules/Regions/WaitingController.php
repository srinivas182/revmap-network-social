<?php

declare(strict_types=1);

namespace App\Modules\Regions;

use App\Modules\Places\Contracts\PlaceFinder;
use App\Modules\Places\Contracts\Suburb;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** "Tell me when you open here." One email, and then the address is forgotten. */
final readonly class WaitingController
{
    public function __construct(private PlaceFinder $places) {}

    public function index(Request $request): Response
    {
        $slug = (string) $request->string('suburb')->limit(120, '');
        $one = $slug === '' ? null : ($this->places->named([$slug])[$slug] ?? null);

        return Inertia::render('regions/waiting', ['suburb' => $one === null ? null : ['slug' => $one->slug, 'label' => $one->label()], 'isOpen' => $one !== null && self::isOpen($one), 'what' => Waiting::WHAT, 'email' => $request->user()?->email, 'done' => $request->session()->get('waits')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $input = $request->validate(['suburb' => ['required', 'string', 'max:120'], 'email' => ['required', 'email:rfc,filter', 'max:190'], 'what' => ['required', Rule::in(array_keys(Waiting::WHAT))], 'agree' => ['accepted']], ['suburb.required' => 'Choose a suburb from the list.', 'email.required' => 'Write your email.', 'email.email' => 'This does not look like an email.', 'agree.accepted' => 'Please say yes, so we may write to you.']);
        $one = $this->places->named([$input['suburb']])[$input['suburb']] ?? throw ValidationException::withMessages(['suburb' => 'Choose a suburb from the list.']);

        if (self::isOpen($one)) {
            return redirect('/search')->with('message', "We are open in {$one->name} already. Have a look.");
        }

        $email = Str::lower(trim((string) $input['email']));
        $person = Waiting::mark($email);

        // The page says the same in every case, so nobody learns who waits here.
        if (Waiting::query()->where('person', $person)->count() < Waiting::MOST) {
            Waiting::query()->firstOrCreate(['person' => $person, 'slug' => $one->slug], ['suburb' => $one->name, 'state' => $one->state, 'postcode' => $one->postcode, 'what' => $input['what'], 'email' => $email, 'token' => Str::random(40), 'created_at' => now()]);
        }

        return redirect('/waiting')->with('waits', $one->label());
    }

    /** The page asks once more, because a virus check opens every link. */
    public function ask(string $token): Response
    {
        return Inertia::render('regions/waiting-stop', ['token' => $token, 'suburb' => Waiting::query()->where('token', $token)->value('suburb')]);
    }

    public function stop(string $token): RedirectResponse
    {
        Waiting::query()->where('token', $token)->delete();

        return redirect("/waiting/stop/{$token}");
    }

    private static function isOpen(Suburb $one): bool
    {
        return Region::query()->whereNotNull('opened_at')->where('state', $one->state)->whereJsonContains('postcodes', $one->postcode)->exists();
    }
}
