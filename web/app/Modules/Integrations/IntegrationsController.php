<?php

declare(strict_types=1);

namespace App\Modules\Integrations;

use App\Models\User;
use App\Platform\Roles\StaffArea;
use App\Platform\Settings\Settings;
use App\Platform\Work\SecondPerson;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class IntegrationsController
{
    public function __construct(private readonly Integrations $integrations, private readonly Settings $settings) {}

    public function index(): Response
    {
        $saved = Integration::query()->get()->keyBy('service');

        return Inertia::render('integrations/index', [
            'services' => array_map(
                fn (Service $service): array => $this->summary($service, $saved->get($service->key)),
                array_values($this->integrations->services()),
            ),
        ]);
    }

    public function show(string $key): Response
    {
        $service = $this->service($key);
        $saved = Integration::query()->find($key);

        return Inertia::render('integrations/show', [
            'service' => [
                ...$this->summary($service, $saved),
                'guide' => Guides::for($key),
                'settings' => array_map(function (string $one): array {
                    $setting = $this->settings->definition($one);

                    return ['key' => $one, 'label' => $setting->label, 'help' => $setting->help, 'type' => $setting->type, 'value' => $this->settings->real($one)];
                }, Guides::for($key)->settings ?? []),
                'fields' => array_map(fn (Field $field): array => [
                    'key' => $field->key,
                    'label' => $field->label,
                    'help' => $field->help,
                    'secret' => $field->secret,
                    'options' => $field->options,
                    ...$this->shown($field, $saved->credentials[$field->key] ?? null),
                ], $service->fields),
            ],
        ]);
    }

    public function update(Request $request, string $key): RedirectResponse
    {
        $service = $this->service($key);
        $saved = Integration::query()->find($key)->credentials ?? [];
        $rules = [];

        foreach ($service->fields as $field) {
            $rules[$field->key] = array_values(array_filter([
                isset($saved[$field->key]) ? 'nullable' : 'required',
                'string', 'max:'.$field->max,
                $field->pattern === null ? null : 'regex:'.$field->pattern,
                $field->options === [] ? null : Rule::in($field->options),
            ]));
        }

        $this->integrations->save($service, $request->validate(
            $rules,
            ['regex' => 'This does not look right. Check it and paste it again.', 'required' => 'Please fill this in.'],
        ));

        return back()->with('message', 'Saved. Press Test to check it works.');
    }

    /** The settings that belong to this service, so nobody has to look for them on another page. */
    public function settings(#[CurrentUser] User $user, Request $request, SecondPerson $second, string $key): RedirectResponse
    {
        $service = $this->service($key);
        $rules = [];

        foreach (Guides::for($key)->settings ?? [] as $one) {
            $rules[self::box($one)] = $this->settings->definition($one)->validationRules();
        }

        $input = $request->validate($rules, ['required' => 'Please fill this in.', 'regex' => 'This does not look right.']);
        $reason = "Changed on the page of {$service->name}";
        $asked = false;

        foreach (Guides::for($key)->settings ?? [] as $one) {
            $setting = $this->settings->definition($one);
            $value = $setting->cast($input[self::box($one)] ?? null);
            $now = $this->settings->real($one);

            if ($value === $now) {
                continue;
            }

            if ($setting->isSensitive && $second->isNeeded($user, StaffArea::Switches)) {
                $second->ask($user, StaffArea::Switches, 'control.setting', ['key' => $one, 'value' => $value, 'reason' => $reason], "{$setting->label}: ".($value ?? 'empty'), 'Now: '.($now ?? 'empty').". {$setting->help}", $reason);
                $asked = true;
            } else {
                $this->settings->set($one, $value, $reason);
            }
        }

        return back()->with('message', $asked ? 'Saved. Another person must agree with some of it. It is in their list.' : 'Saved.');
    }

    /** A dot in the name of a box means something else to Laravel. */
    private static function box(string $setting): string
    {
        return str_replace('.', '_', $setting);
    }

    public function test(string $key): RedirectResponse
    {
        abort_unless(Integration::query()->whereKey($key)->exists(), 404);

        return back()->with('message', $this->integrations->test($this->service($key))->message);
    }

    public function switch(Request $request, string $key): RedirectResponse
    {
        abort_unless(Integration::query()->whereKey($key)->exists(), 404);

        $on = $request->validate(['on' => ['required', 'boolean']])['on'];
        $service = $this->service($key);

        return $this->integrations->switch($service, (bool) $on)
            ? back()->with('message', $service->name.($on ? ' is on.' : ' is off.'))
            : back()->withErrors(['on' => 'Press Test first. A service can be switched on after its test passes.']);
    }

    private function service(string $key): Service
    {
        $service = $this->integrations->services()[$key] ?? null;

        abort_if($service === null || $service->planned !== null, 404);

        return $service;
    }

    /** @return array<string, mixed> */
    private function summary(Service $service, ?Integration $saved): array
    {
        return [
            'key' => $service->key,
            'name' => $service->name,
            'group' => $service->group,
            'purpose' => $service->purpose,
            'first' => Guides::for($service->key)->first ?? 0,
            'planned' => $service->planned,
            'on' => $saved->is_on ?? false,
            'note' => $saved?->note,
            'onlyOne' => $service->onlyOne,
            'keyless' => $service->fields === [] && $service->planned === null,
            'saved' => $saved !== null,
            'page' => $service->page,
            'testOk' => $saved?->test_ok,
            'testMessage' => $saved?->test_message,
            'testedAt' => $saved?->tested_at?->toIso8601String(),
        ];
    }

    /**
     * What may be sent to the page. A secret is never sent back, only its ending.
     *
     * @return array{value: string, hint: string|null}
     */
    private function shown(Field $field, ?string $value): array
    {
        if ($value === null) {
            return ['value' => $field->suggested, 'hint' => null];
        }

        return $field->secret
            ? ['value' => '', 'hint' => mb_strlen($value) >= 16 ? 'Saved, ends in '.mb_substr($value, -4) : 'Saved']
            : ['value' => $value, 'hint' => null];
    }
}
