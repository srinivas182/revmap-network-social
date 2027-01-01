<?php

declare(strict_types=1);

namespace App\Modules\Messages;

use App\Models\User;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Live;
use App\Modules\Messages\Contracts\Messenger;
use App\Modules\Messages\Contracts\Notifier;
use App\Platform\Features\Features;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

final class AlertsController
{
    public function __construct(private readonly CurrentRole $current) {}

    public function index(#[CurrentUser] User $user, Messenger $messenger, Features $features): Response
    {
        $choices = Choices::of($user->id);
        $kinds = AlertKind::for($this->current->get()->role ?? Role::Buyer);
        // Nobody chooses about news that cannot come.
        $needs = [AlertKind::Reward->value => 'rewards.on', AlertKind::Idea->value => 'module.ideas', AlertKind::Seen->value => 'tools.checks', AlertKind::Card->value => 'module.records', AlertKind::Stay->value => 'module.stays', AlertKind::Group->value => 'module.groups', AlertKind::Sale->value => 'module.sellers', AlertKind::Offer->value => 'module.offers', AlertKind::Early->value => 'early.on', AlertKind::Client->value => 'module.clients', AlertKind::Rent->value => 'module.rentals', AlertKind::Review->value => 'module.reviews', AlertKind::News->value => 'messages.news', AlertKind::Flow->value => 'module.workflows'];
        $kinds = array_values(array_filter($kinds, fn (AlertKind $one): bool => ! isset($needs[$one->value]) || $features->enabled($needs[$one->value], $user)));
        $page = DB::table('alerts')->where('user_id', $user->id)->orderByDesc('id')->cursorPaginate(30);

        return Inertia::render('messages/alerts', [
            'alerts' => array_map(fn (stdClass $one): array => ['id' => $one->id, 'kind' => $one->kind, 'title' => $one->title, 'words' => $one->words, 'at' => CarbonImmutable::parse($one->created_at)->toIso8601String(), 'isNew' => $one->read_at === null], $page->items()),
            'older' => $page->nextPageUrl(), 'newer' => $page->previousPageUrl(),
            'kinds' => array_map(fn (AlertKind $one): array => ['key' => $one->value, 'label' => $one->label(), 'about' => $one->about(), 'email' => $choices->wantsEmail($one), 'text' => $choices->wantsText($one), 'push' => $choices->wantsPush($one)], $kinds),
            'quiet' => ['from' => $choices->quiet_from, 'to' => $choices->quiet_to, 'emails' => $choices->quiet_emails, 'zone' => $choices->zone], 'zones' => Choices::ZONES,
            'texts' => $messenger->canText() && $features->enabled('messages.texts', $user), 'hasPhone' => $user->phone_verified_at !== null,
        ]);
    }

    /** Opens the page an alert is about, and marks it as read. */
    public function open(#[CurrentUser] User $user, Notifier $notifier, int $id): RedirectResponse
    {
        $one = DB::table('alerts')->where(['id' => $id, 'user_id' => $user->id])->first() ?? abort(404);
        $notifier->seen($user->id, $one->key);

        return redirect()->to((string) $one->link);
    }

    /** Two numbers for the bell and the menu. A page asks for them when the live line says so. */
    public function count(#[CurrentUser] User $user, Bell $bell): JsonResponse
    {
        return response()->json($bell->numbers($user));
    }

    public function read(#[CurrentUser] User $user, Live $live): RedirectResponse
    {
        DB::table('alerts')->where('user_id', $user->id)->whereNull('read_at')->update(['read_at' => now(), 'email_at' => null, 'text_at' => null, 'push_at' => null]);
        $live->nudge([$user->id], 'alerts');

        return back();
    }

    public function choose(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $keys = array_column(AlertKind::cases(), 'value');
        $input = $request->validate(['email' => ['required', 'array:'.implode(',', $keys)], 'email.*' => ['boolean'], 'text' => ['required', 'array:'.implode(',', $keys)], 'text.*' => ['boolean'], 'quiet_from' => ['required', 'date_format:H:i'], 'quiet_to' => ['required', 'date_format:H:i'], 'quiet_emails' => ['required', 'boolean'], 'zone' => ['required', Rule::in(array_keys(Choices::ZONES))]]);
        $old = Choices::of($user->id);
        Choices::query()->updateOrCreate(['user_id' => $user->id], [...$input, 'email' => [...$old->email, ...array_map(boolval(...), $input['email'])], 'text' => [...$old->text, ...array_map(boolval(...), $input['text'])]]);

        return back()->with('message', 'Saved.');
    }
}
