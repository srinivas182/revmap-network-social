<?php

declare(strict_types=1);

namespace App\Modules\Market;

use App\Models\User;
use App\Platform\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

/** SRE adds official files, sees how close the ranges are, and answers people who doubt a sale. */
final class AdminController
{
    public function index(Accuracy $accuracy): Response
    {
        return Inertia::render('market/admin', [
            'sources' => array_map(fn (Source $one): array => ['value' => $one->value, ...$one->about()], Source::cases()), 'kinds' => [...Sale::KINDS, 'rent-house' => 'House rents', 'rent-unit' => 'Unit rents'],
            'files' => Load::query()->orderByDesc('id')->limit(60)->get()->map(fn (Load $one): array => ['id' => $one->id, 'name' => $one->name, 'publisher' => $one->publisher, 'state' => $one->state, 'what' => $one->what, 'kind' => $one->kind, 'status' => $one->status, 'problem' => $one->problem, 'rows' => $one->rows, 'skipped' => $one->skipped, 'until' => $one->last_on?->toDateString(), 'at' => $one->created_at->toIso8601String()]),
            'numbers' => ['sales' => Sale::query()->whereNull('hidden_at')->count(), 'own' => Sale::query()->whereNotNull('listing_id')->count(), 'suburbs' => Sale::query()->distinct()->count('suburb'), 'middles' => DB::table('market_middles')->distinct()->count('suburb')],
            'states' => Sale::query()->selectRaw('state, count(*) as total')->groupBy('state')->orderByDesc('total')->pluck('total', 'state'), 'tests' => array_values($accuracy->now()),
            'history' => DB::table('market_tests')->orderBy('day')->get(['day', 'state', 'close', 'given'])->map(fn (stdClass $one): array => ['day' => (string) $one->day, 'state' => (string) $one->state, 'close' => $one->given === 0 ? null : (int) round($one->close * 100 / $one->given)]),
            'doubts' => DB::table('market_doubts')->join('market_sales', 'market_sales.id', '=', 'sale_id')->leftJoin('market_files', 'market_files.id', '=', 'file_id')->whereNull('decided_at')->orderBy('market_doubts.id')->limit(100)->get(['market_doubts.id', 'market_doubts.words', 'market_doubts.created_at', 'address', 'price', 'sold_on', 'publisher', 'listing_id'])->map(fn (stdClass $one): array => ['id' => $one->id, 'words' => $one->words, 'at' => CarbonImmutable::parse($one->created_at)->toIso8601String(), 'address' => $one->address, 'price' => $one->price, 'soldOn' => $one->sold_on, 'from' => $one->publisher ?? 'Social Real Estate', 'listing' => $one->listing_id]),
        ]);
    }

    public function store(#[CurrentUser] User $user, Request $request, Audit $audit): RedirectResponse
    {
        $source = Source::from($request->validate(['source' => ['required', Rule::enum(Source::class)]])['source']);
        $about = $source->about();
        $input = $request->validate([
            'file' => ['required', 'file', $about['what'] === 'sales' ? 'extensions:csv,zip,dat' : 'extensions:csv', 'max:204800'],
            'state' => [Rule::requiredIf($about['state'] === null), 'nullable', Rule::in(['VIC', 'NSW', 'QLD', 'SA', 'WA', 'TAS', 'ACT', 'NT'])], 'kind' => [Rule::requiredIf($about['what'] === 'middles' && $about['kind'] === null), 'nullable', Rule::in(['house', 'unit', 'land', 'rent-house', 'rent-unit'])],
            'publisher' => [Rule::requiredIf($about['publisher'] === null), 'nullable', 'string', 'max:120'], 'licence' => [Rule::requiredIf($about['licence'] === null), 'nullable', 'string', 'max:120'], 'link' => [Rule::requiredIf($about['link'] === null), 'nullable', 'url:https', 'max:300'],
        ], ['file.extensions' => $about['what'] === 'sales' ? 'Choose a .csv, .zip or .DAT file.' : 'Choose a file that ends in .csv', 'licence.required' => 'Say which licence lets us show this.', 'publisher.required' => 'Say who published it.', 'link.required' => 'Add the page where it came from.']);
        $path = $input['file']->store('market', 'local');
        abort_if(! is_string($path), 500);
        $file = Load::query()->create(['what' => $about['what'], 'kind' => $about['kind'] ?? $input['kind'] ?? null, 'state' => $about['state'] ?? $input['state'], 'publisher' => $about['publisher'] ?? $input['publisher'], 'licence' => $about['licence'] ?? $input['licence'], 'link' => $about['link'] ?? $input['link'], 'name' => mb_substr($input['file']->getClientOriginalName(), 0, 200), 'user_id' => $user->id]);
        $audit->record('market.file-added', "market-file:{$file->id}", after: ['name' => $file->name, 'publisher' => $file->publisher, 'licence' => $file->licence]);
        ReadFile::dispatch($file->id, $path)->afterCommit();

        return back()->with('message', 'We read it now. This can take some minutes.');
    }

    /** Takes a file away with everything that came from it. */
    public function drop(Audit $audit, int $id): RedirectResponse
    {
        $file = Load::query()->findOrFail($id);
        $audit->record('market.file-dropped', "market-file:{$id}", before: ['name' => $file->name, 'rows' => $file->rows]);
        $file->delete();

        return back()->with('message', 'Taken away, with all its figures.');
    }

    public function decide(#[CurrentUser] User $user, Request $request, Audit $audit, int $id): RedirectResponse
    {
        $do = $request->validate(['do' => ['required', Rule::in(['right', 'wrong'])]])['do'];
        $doubt = DB::table('market_doubts')->where('id', $id)->whereNull('decided_at')->first() ?? abort(404);
        DB::table('market_doubts')->where('sale_id', $doubt->sale_id)->whereNull('decided_at')->update(['decision' => $do, 'decided_by' => $user->id, 'decided_at' => now()]);
        $do === 'wrong' && Sale::query()->whereKey($doubt->sale_id)->update(['hidden_at' => now()]);
        $audit->record("market.sale-{$do}", "market-sale:{$doubt->sale_id}");

        return back()->with('message', $do === 'wrong' ? 'We do not use this sale any more.' : 'The sale stays.');
    }

    public function test(Accuracy $accuracy): RedirectResponse
    {
        return back()->with('message', number_format($accuracy->test()).' homes tried.');
    }
}
