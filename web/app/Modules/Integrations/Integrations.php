<?php

declare(strict_types=1);

namespace App\Modules\Integrations;

use App\Modules\Integrations\Contracts\Credentials;
use App\Modules\Integrations\Contracts\DataFiles;
use App\Modules\Integrations\Contracts\KeptKeys;
use App\Modules\Integrations\Contracts\KeyAges;
use App\Modules\Integrations\Contracts\ServiceNotes;
use App\Platform\Audit\Audit;
use App\Platform\Audit\AuditEntry;
use App\Platform\Events\EventRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

final class Integrations implements Credentials, DataFiles, KeptKeys, KeyAges, ServiceNotes
{
    public function __construct(
        private readonly Catalogue $catalogue,
        private readonly Audit $audit,
        private readonly EventRecorder $events,
    ) {}

    public function for(string $service): ?array
    {
        $saved = Integration::query()->find($service);

        return $saved?->is_on ? $saved->credentials : null;
    }

    public function kept(string $service): ?array
    {
        return Integration::query()->find($service)?->credentials;
    }

    /**
     * Saves new details. A secret left empty keeps its saved value. New details
     * have not been tested, so the service is switched off until they pass.
     *
     * @param  array<string, string|null>  $input
     */
    public function save(Service $service, array $input): void
    {
        DB::transaction(function () use ($service, $input): void {
            $saved = Integration::query()->lockForUpdate()->find($service->key)
                ?? new Integration(['service' => $service->key, 'credentials' => []]);

            $before = $saved->credentials;
            $after = $before;

            foreach ($service->fields as $field) {
                $value = trim((string) ($input[$field->key] ?? ''));

                if ($value !== '') {
                    $after[$field->key] = $value;
                }
            }

            $changed = array_keys(array_diff_assoc($after, $before));

            // A service without keys, such as OpenStreetMap, still needs its row.
            if ($changed === [] && $saved->exists) {
                return;
            }

            $saved->fill([
                'credentials' => $after, 'is_on' => false, 'test_ok' => null, 'test_message' => null, 'tested_at' => null, 'note' => null,
            ])->save();

            // Field names only. The values never leave the encrypted column.
            $this->audit->record('integration.saved', $service->key, after: ['fields' => $changed]);
        });
    }

    public function test(Service $service): TestResult
    {
        $saved = Integration::query()->findOrFail($service->key);

        try {
            $result = $service->test === null
                ? new TestResult(false, 'This service has no test yet.')
                : ($service->test)($saved->credentials);
        } catch (Throwable $error) {
            report($error);
            $result = new TestResult(false, 'We could not reach the service. Try again soon.');
        }

        $saved->update([
            'test_ok' => $result->ok,
            'test_message' => $result->message,
            'tested_at' => now(),
            'is_on' => $saved->is_on && $result->ok,
        ]);
        $this->audit->record('integration.tested', $service->key, after: ['passed' => $result->ok]);

        return $result;
    }

    public function switch(Service $service, bool $on): bool
    {
        $saved = Integration::query()->findOrFail($service->key);

        if ($on && $saved->test_ok !== true) {
            return false;
        }

        if ($saved->is_on !== $on) {
            DB::transaction(function () use ($saved, $service, $on): void {
                foreach ($on && $service->onlyOne ? $this->services() : [] as $other) {
                    if ($other->group === $service->group && $other->key !== $service->key && Integration::query()->whereKey($other->key)->where('is_on', true)->update(['is_on' => false]) > 0) {
                        $this->audit->record('integration.switched', $other->key, ['on' => true], ['on' => false], "{$service->name} took its place");
                    }
                }

                $saved->update(['is_on' => $on]);
                $this->audit->record('integration.switched', $service->key, ['on' => ! $on], ['on' => $on]);
                $this->events->record(new IntegrationSwitched($service->key, $on));
            });
        }

        return true;
    }

    public function write(string $service, string $note): void
    {
        Integration::query()->whereKey($service)->update(['note' => mb_substr($note, 0, 300)]);
    }

    public function has(string $service): bool
    {
        return Integration::query()->whereKey($service)->whereNotNull('note')->exists();
    }

    public function state(string $service): array
    {
        $saved = Integration::query()->find($service);
        $values = [];

        foreach ($this->services()[$service]->fields as $field) {
            // A secret never leaves its page.
            $field->secret || $values[$field->key] = (string) ($saved->credentials[$field->key] ?? $field->suggested);
        }

        return ['on' => $saved->is_on ?? false, 'note' => $saved?->note, 'values' => $values];
    }

    public function start(string $service, array $values): ?string
    {
        $one = $this->services()[$service];

        foreach ($one->fields as $field) {
            if ($field->pattern !== null && preg_match($field->pattern, $values[$field->key] ?? '') !== 1) {
                return "{$field->label}: this does not look right. {$field->help}.";
            }
        }

        $this->save($one, $values);
        $result = $this->test($one);

        if (! $result->ok) {
            return $result->message;
        }

        // Off and on again, so the same file can be fetched a second time.
        $this->switch($one, false);
        $this->switch($one, true);

        return null;
    }

    public function given(string $service, array $values, string $note): void
    {
        $saved = Integration::query()->find($service) ?? new Integration(['service' => $service, 'credentials' => []]);
        $saved->fill(['credentials' => [...$saved->credentials, ...$values], 'is_on' => true, 'test_ok' => true, 'test_message' => 'The file was sent by hand and is in use.', 'tested_at' => now(), 'note' => mb_substr($note, 0, 300)])->save();
        $this->audit->record('integration.given', $service, after: ['fields' => array_keys($values)]);
    }

    public function ages(): array
    {
        // The row also changes with each test, so the history says when a key was typed.
        $typed = AuditEntry::query()->toBase()->where('action', 'integration.saved')->groupBy('subject')->selectRaw('subject, max(created_at) as at')->pluck('at', 'subject');
        $services = $this->services();
        $ages = [];

        foreach (Integration::query()->where('is_on', true)->get() as $one) {
            $service = $services[$one->service] ?? null;

            if ($service !== null && array_filter($service->fields, fn (Field $field): bool => $field->secret) !== []) {
                $ages[] = ['name' => $service->name, 'href' => "/admin/integrations/{$one->service}", 'since' => CarbonImmutable::parse($typed[$one->service] ?? $one->created_at)];
            }
        }

        usort($ages, fn (array $a, array $b): int => $a['since'] <=> $b['since']);

        return $ages;
    }

    /** @return array<string, Service> */
    public function services(): array
    {
        return $this->catalogue->all();
    }
}
