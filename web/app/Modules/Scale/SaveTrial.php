<?php

declare(strict_types=1);

namespace App\Modules\Scale;

use App\Platform\Speed\Measure;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Keeps the result file of a load test or a drill, so HQ sees it. */
final class SaveTrial extends Command
{
    protected $signature = 'platform:trial-save {file : The result file}';

    protected $description = 'Keep the result of a load test or a recovery drill';

    public function handle(): int
    {
        $file = (string) $this->argument('file');

        if (! File::exists($file)) {
            $this->error('This file does not exist.');

            return self::FAILURE;
        }

        $data = Validator::make((array) json_decode(File::get($file), true), [
            'kind' => ['required', Rule::enum(Kind::class)], 'place' => ['required', 'string', 'max:120'], 'homes' => ['nullable', 'integer', 'min:0'], 'people' => ['nullable', 'integer', 'min:0'], 'done_at' => ['required', 'date', 'before:tomorrow'],
            'results' => ['required', 'array', 'min:1', 'max:60'], 'results.*.name' => ['required', 'string', 'max:120'], 'results.*.first' => ['required', 'numeric'], 'results.*.usual' => ['required', 'numeric'], 'results.*.target' => ['required', 'numeric'], 'results.*.unit' => ['present', 'nullable', 'string', 'max:20'], 'results.*.note' => ['present', 'nullable', 'string', 'max:300'],
        ]);

        if ($data->fails()) {
            $this->error((string) $data->errors()->first());

            return self::FAILURE;
        }

        /** @var array{kind: string, place: string, homes?: int|null, people?: int|null, done_at: string, results: list<array{name: string, first: float|int, usual: float|int, target: float|int, unit: string|null, note: string|null}>} $good */
        $good = $data->validated();
        // The file never says by itself that it passed. That is worked out here.
        $results = array_map(fn (array $one): array => (new Measure($one['name'], (float) $one['first'], (float) $one['usual'], (float) $one['target'], (string) $one['unit'], (string) $one['note']))->toArray(), $good['results']);
        Trial::query()->create(['kind' => $good['kind'], 'place' => $good['place'], 'homes' => $good['homes'] ?? null, 'people' => $good['people'] ?? null, 'done_at' => $good['done_at'], 'ok' => ! in_array(false, array_column($results, 'ok'), true), 'results' => $results]);
        $this->info('Saved. HQ sees it under Speed and drills.');

        return self::SUCCESS;
    }
}
