<?php

declare(strict_types=1);

namespace App\Modules\Integrations;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class IntegrationsController
{
    public function __construct(private readonly Integrations $integrations) {}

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
                'string', 'max:500',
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
            return ['value' => '', 'hint' => null];
        }

        return $field->secret
            ? ['value' => '', 'hint' => mb_strlen($value) >= 16 ? 'Saved, ends in '.mb_substr($value, -4) : 'Saved']
            : ['value' => $value, 'hint' => null];
    }
}
