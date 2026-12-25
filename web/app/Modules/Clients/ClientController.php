<?php

declare(strict_types=1);

namespace App\Modules\Clients;

use App\Models\User;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Notifier;
use App\Modules\People\Contracts\PublicPeople;
use App\Platform\Audit\Audit;
use App\Platform\Support\SafeFiles;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** For the client: their own search, and nobody else's. */
final class ClientController
{
    public function __construct(private readonly Show $show, private readonly Notifier $notifier, private readonly PublicPeople $people, private readonly SafeFiles $files) {}

    public function index(#[CurrentUser] User $user): Response|RedirectResponse
    {
        $all = Brief::query()->with('agent:id,name')->where('user_id', $user->id)->orderByDesc('id')->get();

        return $all->count() === 1 ? redirect("/my-search/{$all[0]->id}") : Inertia::render('clients/mine', ['searches' => $all->map(fn (Brief $one): array => ['id' => $one->id, 'agent' => $one->agent->name, 'status' => $one->status, 'at' => $one->created_at->toIso8601String()])]);
    }

    /** The invitation works for the person who got the email, and for nobody they send it to. */
    public function enter(#[CurrentUser] User $user, string $token): Response|RedirectResponse
    {
        $brief = Brief::query()->where('token', $token)->firstOrFail();

        if ($user->email_verified_at === null || Str::lower($user->email) !== $brief->email || $brief->user_id !== null && $brief->user_id !== $user->id || $user->id === $brief->agent_id) {
            return Inertia::render('clients/not-yours');
        }

        if ($brief->user_id === null) {
            $brief->update(['user_id' => $user->id, 'joined_at' => now(), 'status' => $brief->status === 'new' ? 'open' : $brief->status]);
            $this->tell($brief, 'joined', "{$brief->name} opened your page", 'Now they can answer you.');
        }

        return redirect("/my-search/{$brief->id}");
    }

    public function show(#[CurrentUser] User $user, int $id): Response
    {
        $brief = $this->mine($user, $id);
        $picks = $this->show->picks($brief);
        $brief->picks()->whereNull('seen_at')->update(['seen_at' => now()]);
        $agent = $this->people->agents([$brief->agent_id])[$brief->agent_id] ?? null;

        return Inertia::render('clients/search', ['search' => $this->show->brief($brief), 'picks' => $picks, 'agent' => ['name' => $brief->agent->name, 'photo' => $agent['photo'] ?? null, 'phone' => $agent['phone'] ?? null, 'slug' => $agent['slug'] ?? null]]);
    }

    public function answer(#[CurrentUser] User $user, Request $request, int $id, int $pick): RedirectResponse
    {
        $brief = $this->mine($user, $id);
        abort_unless($brief->isOpen(), 409);
        $input = $request->validate(['answer' => ['required', Rule::in(['yes', 'maybe', 'no'])], 'reply' => ['nullable', 'string', 'max:500']]);
        $brief->picks()->findOrFail($pick)->update(['answer' => $input['answer'], 'reply' => $input['reply'] ?? null, 'answered_at' => now()]);
        $this->tell($brief, 'answer.'.now()->format('YmdH'), "{$brief->name} answered", 'See what they think of the homes you chose.');

        return back()->with('message', 'Your agent can read it.');
    }

    public function paper(#[CurrentUser] User $user, int $id): HttpResponse
    {
        return $this->files->open($this->mine($user, $id)->paper ?? abort(404));
    }

    /** A yes to the paper that was on the screen. When the agent changed it meanwhile, the yes does not count. */
    public function agree(#[CurrentUser] User $user, Request $request, Audit $audit, int $id): RedirectResponse
    {
        $brief = $this->mine($user, $id);
        $name = $request->validate(['name' => ['required', 'string', 'min:3', 'max:80'], 'sure' => ['accepted']], ['name.required' => 'Type your full name.', 'sure.accepted' => 'Tick the box when you have read it.'])['name'];
        abort_unless($brief->paperState() === 'waits' && $brief->isOpen(), 409);
        $brief->update(['agreed' => ['name' => $name, 'at' => now()->toIso8601String(), 'mark' => (string) $brief->paper_mark]]);
        $audit->record('client.paper-agreed', "client:{$brief->id}", after: ['name' => $name, 'mark' => $brief->paper_mark]);
        $this->tell($brief, "agreed.{$brief->paper_mark}", "{$brief->name} said yes to your agreement", 'You can share homes now.');

        return back()->with('message', 'You said yes. You can read the agreement here at any time.');
    }

    /** They stop at once. What their agreement says about ending it stays between them. */
    public function leave(#[CurrentUser] User $user, int $id): RedirectResponse
    {
        $brief = $this->mine($user, $id);
        $brief->isOpen() && $brief->update(['status' => 'ended', 'ended_at' => now()]);
        $this->tell($brief, 'left', "{$brief->name} ended the search", 'Call them if you did not expect it.');

        return back()->with('message', 'Ended. Your agent knows.');
    }

    private function mine(User $user, int $id): Brief
    {
        return Brief::query()->with('agent')->where('user_id', $user->id)->findOrFail($id);
    }

    private function tell(Brief $brief, string $key, string $title, string $words): void
    {
        $this->notifier->tell($brief->agent, new Alert(AlertKind::Client, "client.{$brief->id}.{$key}", $title, $words, "/clients/{$brief->id}"));
    }
}
