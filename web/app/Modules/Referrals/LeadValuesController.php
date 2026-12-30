<?php

declare(strict_types=1);

namespace App\Modules\Referrals;

use App\Models\User;
use App\Modules\People\Contracts\Memberships;
use App\Modules\People\Contracts\PublicPeople;
use App\Platform\Audit\Audit;
use App\Platform\Roles\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** SRE sets the lowest percentage of each agent for a seller who is sent to them. The agent can go higher, never lower. */
final readonly class LeadValuesController
{
    public function __construct(private Values $values, private PublicPeople $people, private Memberships $members, private Audit $audit) {}

    public function index(Request $request): Response
    {
        $search = trim((string) $request->string('search')->limit(80, ''));
        $like = '%'.addcslashes($search, '%_\\').'%';
        $page = $this->members->with(Role::Agent)
            ->when($search !== '', fn ($query) => $query->where(fn ($any) => $any->whereLike('name', $like)->orWhereLike('email', $like)->orWhere('share_code', mb_strtoupper($search))))->orderBy('name')->orderBy('id')->paginate(25)->withQueryString();
        $ids = array_values(array_map(fn (User $one): int => $one->id, $page->items()));
        $values = $this->values->all($ids);
        $people = $this->people->agents($ids);
        $agencies = $this->people->agencies(array_values(array_filter(array_column($people, 'agencyId'))));

        return Inertia::render('referrals/values', [
            'search' => $search, 'page' => $page->currentPage(), 'pages' => $page->lastPage(), 'found' => $page->total(), 'usual' => $this->values->all([0])[0]['least'], 'most' => Values::MOST,
            'agents' => array_map(fn (User $one): array => ['id' => $one->id, 'name' => $one->name, 'email' => $one->email, 'code' => $one->share_code, 'agency' => $agencies[$people[$one->id]['agencyId'] ?? 0]['name'] ?? null, ...$values[$one->id]], $page->items()),
        ]);
    }

    public function save(Request $request, int $id): RedirectResponse
    {
        $agent = User::query()->findOrFail($id);
        $input = $request->validate(['least' => ['nullable', 'numeric', 'decimal:0,2', 'min:0.01', 'max:'.(Values::MOST / 100)]], ['least.numeric' => 'Write a number, such as 0.15.', 'least.decimal' => 'At most 2 numbers after the point.', 'least.min' => 'More than nothing.', 'least.max' => 'At most '.Bonuses::percent(Values::MOST).'.']);
        $before = $this->values->of($id);
        $this->values->least($id, isset($input['least']) ? (int) round((float) $input['least'] * 100) : null);
        $this->audit->record('referral.value', "user:{$id}", $before, $this->values->of($id));

        return back()->with('message', "Saved for {$agent->name}. It counts for each seller they accept from now on.");
    }
}
