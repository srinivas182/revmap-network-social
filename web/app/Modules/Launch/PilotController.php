<?php

declare(strict_types=1);

namespace App\Modules\Launch;

use App\Models\User;
use App\Platform\Audit\Audit;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

/** The page of a pilot agency: how far they are, how each day was, and one button that says yes. */
final readonly class PilotController
{
    public const ROLES = [Role::Agency, Role::Agent, Role::Staff, Role::PropertyManager];

    public function __construct(private Pilot $pilot, private CurrentRole $current) {}

    public function show(#[CurrentUser] User $user): Response
    {
        $mine = $this->mine();
        $id = (int) $mine->agency_id;

        return Inertia::render('launch/mine', [
            'from' => (string) $mine->starts_on, 'steps' => array_map(fn (array $one): array => ['label' => $one['label'], 'done' => isset($one['days'][$id])], $this->pilot->steps([$id])),
            'today' => PilotDay::query()->where(['user_id' => $user->id, 'day' => Pilot::today()])->first()?->only(['mood', 'words']),
            'days' => PilotDay::query()->with('user:id,name')->where('agency_id', $id)->latest('day')->latest('id')->limit(30)->get()->map(fn (PilotDay $one): array => ['id' => $one->id, 'day' => $one->day->toDateString(), 'who' => $one->user->firstName(), 'mood' => $one->mood, 'words' => $one->words, 'answer' => $one->answer, 'before' => $one->before ?? []]),
            'mayAgree' => $this->current->get()?->role === Role::Agency, 'agreedAt' => $mine->agreed_at === null ? null : CarbonImmutable::parse($mine->agreed_at)->toDateString(),
        ]);
    }

    public function store(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $mine = $this->mine();
        $input = $request->validate(['mood' => ['required', 'integer', 'between:1,3'], 'words' => ['nullable', 'string', 'max:1000', 'required_if:mood,1']], ['mood.required' => 'Choose one.', 'words.required_if' => 'Tell us what went wrong, so we can mend it.']);
        $day = PilotDay::query()->firstOrNew(['user_id' => $user->id, 'day' => Pilot::today()]);
        $new = ['mood' => (int) $input['mood'], 'words' => $input['words'] ?? null];

        // A change keeps what stood there, so the agency and SRE read the whole story.
        if ($day->exists && $day->only(['mood', 'words']) !== $new) {
            $day->before = array_slice([...($day->before ?? []), ['at' => ($day->updated_at ?? $day->created_at)->toIso8601String(), 'mood' => $day->mood, 'words' => $day->words]], -20);
        }

        $day->fill(['agency_id' => $mine->agency_id, ...$new])->save();

        return back()->with('message', 'Thank you. We read it tomorrow morning.');
    }

    public function agree(#[CurrentUser] User $user, Request $request, Audit $audit): RedirectResponse
    {
        $mine = $this->mine();
        abort_unless($this->current->get()?->role === Role::Agency, 403);
        $yes = $request->boolean('yes');
        DB::table('pilot_agencies')->where('agency_id', $mine->agency_id)->update(['agreed_at' => $yes ? now() : null, 'agreed_by' => $yes ? $user->id : null]);
        $audit->record($yes ? 'launch.pilot-yes' : 'launch.pilot-not-yet', "agency:{$mine->agency_id}");

        return back()->with('message', $yes ? 'Thank you. You are ready to go live.' : 'All right. Tell us what is missing.');
    }

    private function mine(): stdClass
    {
        $role = $this->current->get();
        $mine = $role !== null && in_array($role->role, self::ROLES, true) ? $this->pilot->of($role->agencyId) : null;
        abort_if($mine === null, 404);

        return $mine;
    }
}
