<?php

declare(strict_types=1);

namespace App\Modules\Access;

use App\Models\User;
use App\Modules\Integrations\Contracts\MapSource;
use App\Modules\People\Contracts\Memberships;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Permission;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Settings\Settings;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** What the app needs before anything else, and its sign-in. */
final class AppController
{
    public function __construct(private readonly Features $features, private readonly Settings $settings) {}

    /** Asked each time the app opens: is it new enough, what is switched on, and which map. */
    public function start(Request $request, MapSource $maps): JsonResponse
    {
        $user = $request->user();
        $user = $user instanceof User ? $user : null;
        $on = fn (string $key): bool => $this->features->enabled($key, $user);
        $map = $on('search.map') ? $maps->current() : null;

        return response()->json([
            'open' => $this->features->audience('access.app') !== Audience::Off, 'mine' => $on('access.app'), 'oldest' => (string) $this->settings->get('access.app-oldest'),
            'on' => ['words' => $on('search.plain-words'), 'map' => $map !== null, 'searchAlerts' => $on('search.alerts'), 'ask' => $on('leads.on'), 'visits' => $on('inspections.on'), 'messages' => $on('inbox.on') || $on('support.on'), 'assistant' => $on('assistant.ask'), 'reports' => $on('listings.reports'), 'push' => $on('messages.push'), 'rewards' => $on('rewards.on'), 'wallet' => $on('wallet.on'), 'ideas' => $on('module.ideas'), 'earn' => $on('module.sharing') && $on('sharing.earn'), 'groups' => $on('module.groups'), 'sellers' => $on('module.sellers'), 'offers' => $on('module.offers'), 'moments' => $on('module.moments'), 'early' => $on('early.on'), 'calls' => $on('assistant.ask') && $on('assistant.calls')],
            'map' => $map === null ? null : ['style' => $map['style']],
            'links' => ['join' => url('/join'), 'protect' => url('/account/protect'), 'terms' => url('/terms-and-conditions'), 'privacy' => url('/privacy-policy'), 'help' => $on('support.on') ? url('/help') : url('/contact'), 'site' => url('/')],
        ]);
    }

    public function me(#[CurrentUser] User $user, CurrentRole $current, Devices $devices, Memberships $memberships): JsonResponse
    {
        $role = fn (RoleContext $one): array => ['id' => $one->id, 'key' => $one->role->value, 'label' => $one->label(), 'agency' => $one->agencyName, 'approved' => $one->approved];
        $now = $current->get();

        return response()->json(['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'phone' => $user->phone, 'role' => $now === null ? null : $role($now), 'roles' => array_map($role, $current->all($user)), 'mustProtect' => AppDevice::mustProtect($user, $devices, $memberships), 'mayLeads' => $now?->can(Permission::Leads) === true && in_array($now->role, [Role::Agent, Role::Agency, Role::Staff, Role::PropertyManager, Role::Advertiser], true) && $this->features->enabled('leads.on', $user), 'shareLink' => $user->share_code === null ? null : route('introducer', $user->share_code)]);
    }

    public function email(Request $request, SignIn $signIn): JsonResponse
    {
        $signIn->start($request->validate(['email' => ['required', 'string', 'email', 'max:255']])['email']);

        return response()->json(['now' => $signIn->view()]);
    }

    public function now(SignIn $signIn): JsonResponse
    {
        return response()->json(['now' => $signIn->view()]);
    }

    public function way(Request $request, SignIn $signIn): JsonResponse
    {
        $signIn->choose($request->validate(['way' => ['required', Rule::in(['email', 'text', 'password', 'app', 'backup'])]])['way']);

        return response()->json(['now' => $signIn->view()]);
    }

    public function answer(Request $request, SignIn $signIn, Devices $devices): JsonResponse
    {
        $input = $request->validate(['answer' => ['required', 'string', 'max:200'], 'device' => ['required', 'string', 'max:60', 'regex:/^[\pL\pN .,()_\'-]+$/u']]);
        $user = $signIn->prove($input['answer']);

        return response()->json($user === null ? ['now' => $signIn->view()] : ['token' => $devices->openApp($user, $input['device'], $request->ip())]);
    }

    public function signOut(Request $request): JsonResponse
    {
        Device::query()->whereKey($request->attributes->get('device'))->update(['ended_at' => now(), 'token_hash' => null]);

        return response()->json(['ok' => true]);
    }
}
