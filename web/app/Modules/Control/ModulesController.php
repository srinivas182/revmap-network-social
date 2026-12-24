<?php

declare(strict_types=1);

namespace App\Modules\Control;

use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class ModulesController
{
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
                    'audience' => $features->audience($feature->key)->value,
                    'wholeModule' => $feature->key === $module->switchKey(),
                ], $switches)),
                'settings' => array_map(fn ($setting): array => [
                    'key' => $setting->key,
                    'label' => $setting->label,
                    'help' => $setting->help,
                    'type' => $setting->type,
                    'value' => $settings->get($setting->key),
                ], $module->settings()),
                'failedEvents' => (int) ($deliveries->get($module->key())?->firstWhere('status', 'failed')->total ?? 0),
            ];
        }

        return Inertia::render('control/modules', [
            'modules' => $rows,
            'audiences' => array_map(fn (Audience $audience): array => [
                'value' => $audience->value, 'label' => $audience->label(),
            ], Audience::cases()),
        ]);
    }

    public function updateSwitch(Request $request, Features $features, string $key): RedirectResponse
    {
        abort_unless(isset($features->definitions()[$key]), 404);

        $input = $request->validate([
            'audience' => ['required', Rule::enum(Audience::class)],
            'reason' => ['required', 'string', 'min:3', 'max:300'],
        ]);

        $audience = Audience::from($input['audience']);
        $features->change($key, $audience, $input['reason']);

        return back()->with('message', "{$features->definitions()[$key]->name}: {$audience->label()}.");
    }

    public function updateSetting(Request $request, ModuleRegistry $modules, Settings $settings, string $key): RedirectResponse
    {
        $known = array_merge(...array_map(fn ($module) => array_column($module->settings(), 'key'), array_values($modules->all())));
        abort_unless(in_array($key, $known, true), 404);

        $input = $request->validate([
            'value' => $settings->definition($key)->validationRules(),
            'reason' => ['required', 'string', 'min:3', 'max:300'],
        ]);

        $settings->set($key, $input['value'] ?? null, $input['reason']);

        return back()->with('message', 'Saved.');
    }
}
