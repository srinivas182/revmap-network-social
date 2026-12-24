<?php

declare(strict_types=1);

namespace App\Modules\Integrations;

use App\Modules\Integrations\Contracts\Credentials;
use App\Platform\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Throwable;

final class Integrations implements Credentials
{
    public function __construct(
        private readonly Catalogue $catalogue,
        private readonly Audit $audit,
    ) {}

    public function for(string $service): ?array
    {
        $saved = Integration::query()->find($service);

        return $saved?->is_on ? $saved->credentials : null;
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

            if ($changed === []) {
                return;
            }

            $saved->fill([
                'credentials' => $after, 'is_on' => false, 'test_ok' => null, 'test_message' => null, 'tested_at' => null,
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
            $saved->update(['is_on' => $on]);
            $this->audit->record('integration.switched', $service->key, ['on' => ! $on], ['on' => $on]);
        }

        return true;
    }

    /** @return array<string, Service> */
    public function services(): array
    {
        return $this->catalogue->all();
    }
}
