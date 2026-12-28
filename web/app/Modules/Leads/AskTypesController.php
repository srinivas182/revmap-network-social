<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Platform\Audit\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

/** SRE decides what people can ask for, apart for a home and for an agent. */
final readonly class AskTypesController
{
    public function __construct(private Audit $audit) {}

    public function index(): Response
    {
        $used = DB::table('leads')->where('created_at', '>=', now()->subDays(90))->selectRaw('kind, jsonb_array_elements_text(wants) as want, count(*) as total')->groupBy('kind', 'want')->get()->groupBy('kind');

        return Inertia::render('leads/types', [
            'places' => array_map(fn (string $place, string $label): array => [
                'key' => $place, 'label' => $label,
                'types' => DB::table('ask_types')->where('place', $place)->orderBy('position')->orderBy('id')->get()->map(fn (stdClass $one): array => ['id' => $one->id, 'label' => $one->label, 'needsWords' => (bool) $one->needs_words, 'on' => (bool) $one->is_on, 'used' => (int) ($used->get($place)?->firstWhere('want', $one->key)->total ?? 0)]),
            ], array_keys(AskTypes::PLACES), AskTypes::PLACES), 'most' => AskTypes::MOST,
        ]);
    }

    /** The whole list of one place, as it stands on the page. One that is not sent any more is switched off, because older leads still name it. */
    public function save(Request $request): RedirectResponse
    {
        $input = $request->validate([
            'place' => ['required', Rule::in(array_keys(AskTypes::PLACES))], 'types' => ['required', 'array', 'min:1', 'max:'.AskTypes::MOST], 'types.*.id' => ['nullable', 'integer'], 'types.*.label' => ['required', 'string', 'max:40', 'distinct:ignore_case'], 'types.*.needsWords' => ['required', 'boolean'], 'types.*.on' => ['required', 'boolean'],
        ], ['types.*.label.required' => 'Write a name.', 'types.*.label.distinct' => 'This name is there twice.', 'types.min' => 'Keep at least one.']);
        abort_if(array_filter($input['types'], fn (array $one): bool => (bool) $one['on']) === [], 422, 'Keep at least one switched on.');
        $place = $input['place'];

        DB::transaction(function () use ($place, $input): void {
            $kept = [];

            foreach (array_values($input['types']) as $at => $one) {
                $row = ['label' => trim($one['label']), 'needs_words' => (bool) $one['needsWords'], 'is_on' => (bool) $one['on'], 'position' => $at, 'updated_at' => now()];
                $id = DB::table('ask_types')->where('place', $place)->where('id', $one['id'] ?? 0)->value('id');
                $id === null ? $id = DB::table('ask_types')->insertGetId([...$row, 'place' => $place, 'key' => $this->key($place, $row['label']), 'created_at' => now()]) : DB::table('ask_types')->where('id', $id)->update($row);
                $kept[] = (int) $id;
            }

            DB::table('ask_types')->where('place', $place)->whereNotIn('id', $kept)->update(['is_on' => false, 'position' => 90, 'updated_at' => now()]);
        });
        $this->audit->record('leads.ask-types', "place:{$place}", after: ['types' => array_column($input['types'], 'label')]);

        return back()->with('message', 'Saved. People see it now.');
    }

    private function key(string $place, string $label): string
    {
        $base = Str::limit(Str::slug($label), 15, '') ?: 'other';
        $key = $base;

        for ($n = 2; $key === 'call' || DB::table('ask_types')->where(['place' => $place, 'key' => $key])->exists(); $n++) {
            $key = "{$base}-{$n}";
        }

        return $key;
    }
}
