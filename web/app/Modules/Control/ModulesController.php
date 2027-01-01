<?php

declare(strict_types=1);

namespace App\Modules\Control;

use App\Models\User;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Platform\Audit\AuditEntry;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Roles\Role;
use App\Platform\Roles\StaffArea;
use App\Platform\Settings\SettingDefinition;
use App\Platform\Settings\Settings;
use App\Platform\Work\SecondPerson;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

final class ModulesController
{
    /** What must be ready before a switch does anything. Everything else can go on at once. */
    private const FIRST = [
        'payouts.send' => 'The accountant approves the tax rules, and the bank account of SRE or Stripe payouts are on in Integrations.',
        'assistant.voice' => 'The OpenAI key in Integrations, and its name in the privacy policy.',
        'messages.texts' => 'The Twilio keys in Integrations.', 'inspections.texts' => 'The Twilio keys in Integrations.',
        'messages.push' => 'The phone app.', 'shield.files' => 'The virus service on our server. Without it no file is accepted.',
        'feeds.eagle' => 'This CRM adds SRE to its list.', 'feeds.vault' => 'This CRM adds SRE to its list.', 'feeds.rex' => 'This CRM adds SRE to its list.', 'feeds.reapit' => 'This CRM adds SRE to its list.',
        'feeds.soldly-connect' => 'The Soldly keys in Integrations.',
        'control.second-person' => 'A second person in the SRE team. Until then it changes nothing.',
    ];

    /** The same 8 drawers for everyone. A test checks that no module is forgotten. */
    private const GROUPS = [
        'safety' => ['Sign-in and safety', 'Who gets in, what stops attackers, and copies of the data.', ['access', 'shield', 'control', 'watchover', 'backups', 'health', 'scale']],
        'homes' => ['Homes and search', 'Listings, the website, the map and what CRMs send.', ['listings', 'papers', 'pulse', 'feeds', 'search', 'site', 'market', 'tools', 'regions', 'places', 'files', 'records', 'stays']],
        'clients' => ['Enquiries and clients', 'From the first question to a client for years.', ['leads', 'referrals', 'inbox', 'mailbox', 'inspections', 'contacts', 'campaigns', 'clients', 'meet', 'reviews', 'tasks', 'workflows']],
        'selling' => ['Selling and renting', 'Owners, offers and rental forms.', ['sellers', 'offers', 'rentals']],
        'sharing' => ['Sharing and community', 'Share links, social accounts, groups and the network.', ['sharing', 'social', 'moments', 'network', 'groups', 'rooms']],
        'money' => ['Money', 'What people pay, and what members earn.', ['billing', 'subscriptions', 'boosts', 'adverts', 'rewards', 'ledger', 'payouts']],
        'ai' => ['AI and ideas', 'Ask SRE, the helper, and ideas and faults from people.', ['assistant', 'helper', 'ideas']],
        'team' => ['People, emails and SRE', 'Roles, emails, numbers, and tools of the SRE team.', ['people', 'messages', 'measure', 'reports', 'launch', 'overview', 'integrations', 'design-guide']],
    ];

    public function index(ModuleRegistry $modules, Features $features, Settings $settings): Response
    {
        $deliveries = DB::table('event_deliveries')
            ->where('created_at', '>=', now()->subDay())
            ->selectRaw('module, status, count(*) as total')
            ->groupBy('module', 'status')
            ->get()
            ->groupBy('module');

        $rows = [];

        foreach ($modules->all() as $module) {
            $switches = array_filter(
                $features->definitions(),
                fn (string $key): bool => $key === $module->switchKey()
                    || in_array($key, array_column($module->features(), 'key'), true),
                ARRAY_FILTER_USE_KEY,
            );

            $rows[] = [
                'key' => $module->key(),
                'name' => $module->name(),
                'description' => $module->description(),
                'core' => $module->isCore(),
                'switches' => array_values(array_map(fn ($feature): array => [
                    'key' => $feature->key,
                    'name' => $feature->name,
                    'description' => $feature->description,
                    'audience' => $features->audience($feature->key)->value, 'chosen' => $features->audience($feature->key) === Audience::Chosen ? $this->people($features->chosen($feature->key)) : null, 'usual' => $feature->default->value,
                    'wholeModule' => $feature->key === $module->switchKey(), 'first' => self::FIRST[$feature->key] ?? null,
                ], $switches)),
                'settings' => array_map(fn ($setting): array => [
                    'key' => $setting->key,
                    'label' => $setting->label,
                    'help' => $setting->help,
                    'type' => $setting->type,
                    'value' => $settings->real($setting->key), 'trial' => array_key_exists($setting->key, $settings->trial()) ? $setting->cast($settings->trial()[$setting->key]) : null, 'isTried' => array_key_exists($setting->key, $settings->trial()), 'sensitive' => $setting->isSensitive, 'usual' => $setting->default, 'normal' => $setting->normal,
                ], $module->settings()),
                'failedEvents' => (int) ($deliveries->get($module->key())?->firstWhere('status', 'failed')->total ?? 0),
            ];
        }

        return Inertia::render('control/modules', [
            'modules' => $rows,
            'groups' => array_map(fn (string $key, array $one): array => ['key' => $key, 'name' => $one[0], 'words' => $one[1], 'modules' => $one[2]], array_keys(self::GROUPS), self::GROUPS),
            'audiences' => array_map(fn (Audience $audience): array => [
                'value' => $audience->value, 'label' => $audience->label(),
            ], Audience::cases()),
            'roles' => array_map(fn (Role $one): array => ['key' => $one->value, 'label' => $one->label()], [...Role::open(), Role::Staff]),
        ]);
    }

    /** People and agencies for a switch that is for a few. */
    public function find(Request $request, AgencyDirectory $agencies): JsonResponse
    {
        $words = trim((string) $request->string('q')->limit(60, ''));
        $like = '%'.addcslashes($words, '%_\\').'%';
        $found = array_filter($agencies->approved(), fn (string $name): bool => str_contains(mb_strtolower($name), mb_strtolower($words)));

        return response()->json(mb_strlen($words) < 2 ? [] : [
            ...array_map(fn (int $id, string $name): array => ['kind' => 'agencies', 'id' => $id, 'name' => $name, 'words' => "{$name}, agency"], array_keys(array_slice($found, 0, 5, true)), array_slice($found, 0, 5, true)),
            ...User::query()->where('is_group', false)->where(fn ($any) => $any->whereLike('name', $like)->orWhereLike('email', $like))->orderBy('name')->limit(8)->get(['id', 'name', 'email'])->map(fn (User $one): array => ['kind' => 'people', 'id' => $one->id, 'name' => $one->name, 'words' => "{$one->name}, {$one->email}"])->all(),
        ]);
    }

    /**
     * @param  array{roles: list<string>, agencies: list<int>, people: list<int>}  $list
     * @return array{roles: list<string>, agencies: list<array{id: int, name: string}>, people: list<array{id: int, name: string}>}
     */
    private function people(array $list): array
    {
        $names = fn (array $all): array => array_map(fn (int $id, string $name): array => ['id' => $id, 'name' => $name], array_keys($all), array_values($all));

        return ['roles' => $list['roles'], 'agencies' => $names($list['agencies'] === [] ? [] : app(AgencyDirectory::class)->names($list['agencies'])), 'people' => $names($list['people'] === [] ? [] : User::query()->whereKey($list['people'])->pluck('name', 'id')->all())];
    }

    public function updateSwitch(#[CurrentUser] User $user, Request $request, Features $features, SecondPerson $second, string $key): RedirectResponse
    {
        abort_unless(isset($features->definitions()[$key]), 404);

        $input = $request->validate([
            'audience' => ['required', Rule::enum(Audience::class)],
            'reason' => ['required', 'string', 'min:3', 'max:300'],
            'roles' => ['array', 'max:12'], 'roles.*' => [Rule::enum(Role::class)], 'agencies' => ['array', 'max:200'], 'agencies.*' => ['integer', 'exists:agencies,id'], 'people' => ['array', 'max:500'], 'people.*' => ['integer', 'exists:users,id'],
        ]);

        $audience = Audience::from($input['audience']);
        $chosen = $audience === Audience::Chosen ? ['roles' => array_values($input['roles'] ?? []), 'agencies' => array_map(intval(...), array_values($input['agencies'] ?? [])), 'people' => array_map(intval(...), array_values($input['people'] ?? []))] : null;

        if ($chosen !== null && array_filter($chosen) === []) {
            throw ValidationException::withMessages(['audience' => 'Choose at least one role, agency or person.']);
        }

        // Nobody switches off the second person alone.
        if ($key === 'control.second-person' && $second->isNeeded($user, StaffArea::Switches)) {
            $second->ask($user, StaffArea::Switches, 'control.setting', ['switch' => $key, 'audience' => $audience->value, 'reason' => $input['reason']], "{$features->definitions()[$key]->name}: {$audience->label()}", "Now: {$features->audience($key)->label()}.", $input['reason']);

            return back()->with('message', 'Another person must agree. It is in their list.');
        }

        $features->change($key, $audience, $input['reason'], $chosen);

        return back()->with('message', "{$features->definitions()[$key]->name}: {$audience->label()}.");
    }

    public function updateSetting(#[CurrentUser] User $user, Request $request, Settings $settings, SecondPerson $second, string $key): RedirectResponse
    {
        $definition = self::setting($settings, $key);
        $input = $request->validate(['value' => $definition->validationRules(), 'reason' => ['required', 'string', 'min:3', 'max:300']]);
        $value = $definition->cast($input['value'] ?? null);

        if ($definition->isSensitive && $value !== $settings->real($key) && $second->isNeeded($user, StaffArea::Switches)) {
            $second->ask($user, StaffArea::Switches, 'control.setting', ['key' => $key, 'value' => $value, 'reason' => $input['reason']], "{$definition->label}: ".self::words($value), 'Now: '.self::words($settings->real($key)).". {$definition->help}", $input['reason']);

            return back()->with('message', 'Another person must agree. It is in their list.');
        }

        $settings->set($key, $value, $input['reason']);

        return back()->with('message', 'Saved.');
    }

    /** What it was before, by whom and why. Any of these can be put back. */
    public function history(Request $request): JsonResponse
    {
        $input = $request->validate(['kind' => ['required', Rule::in(['setting', 'switch'])], 'key' => ['required', 'string', 'max:80']]);
        $field = $input['kind'] === 'setting' ? 'value' : 'audience';
        $rows = AuditEntry::query()->with('user:id,name')->where(['action' => "{$input['kind']}.changed", 'subject' => $input['key']])->latest('id')->limit(12)->get();

        return response()->json(['changes' => $rows->map(fn (AuditEntry $one): array => ['id' => $one->id, 'at' => $one->created_at->toIso8601String(), 'who' => $one->user->name ?? 'System', 'why' => $one->reason, 'before' => $one->before[$field] ?? null, 'after' => $one->after[$field] ?? null])]);
    }

    public static function setting(Settings $settings, string $key): SettingDefinition
    {
        try {
            return $settings->definition($key);
        } catch (InvalidArgumentException) {
            abort(404);
        }
    }

    private static function words(string|int|bool|null $value): string
    {
        return match ($value) {
            null => 'not set', true => 'yes', false => 'no', default => Str::limit((string) $value, 100)
        };
    }
}
