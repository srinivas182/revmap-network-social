<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Models\User;
use App\Modules\People\Contracts\Field;
use App\Platform\Audit\Audit;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Roles\StaffArea;
use App\Platform\Settings\Settings;
use Closure;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Where a person sends the details that open their role. */
final class ChecksController
{
    public const STATES = ['VIC', 'NSW', 'QLD', 'WA', 'SA', 'TAS', 'ACT', 'NT'];

    public function current(CurrentRole $current): RedirectResponse
    {
        $role = $current->get();

        return redirect($role !== null && $role->role->needsAbn() ? "/checks/{$role->id}" : '/dashboard');
    }

    public function show(#[CurrentUser] User $user, int $id): Response
    {
        $membership = $this->own($user, $id);
        $last = $membership->checks()->with('documents')->latest('id')->first();
        // Who changes to another agency keeps the same ABN and licence, so nobody types them twice.
        $before = $last === null ? Check::query()->whereHas('membership', fn ($query) => $query->where(['user_id' => $user->id, 'role' => $membership->role->value]))->latest('id')->first() : null;

        return Inertia::render('people/check', [
            'membership' => ['id' => $membership->id, 'role' => $membership->role->label(), 'status' => $membership->status, 'agency' => $membership->agency?->name, 'needsName' => in_array($membership->role, [Role::Agency, Role::Community, Role::Advertiser], true), 'needsLicence' => $membership->role->needsLicence(), 'needsProof' => $membership->role === Role::Community],
            'asked' => $membership->agency_id !== null || ! in_array($membership->role, AgencyRequests::ROLES, true) ? null : ['open' => true, 'must' => app(RoleRules::class)->throughAgency(), 'now' => ($ask = AgencyRequest::query()->with('agency')->where('membership_id', $membership->id)->latest('id')->first()) === null ? null : ['name' => $ask->agency->name, 'status' => $ask->status]],
            'others' => Membership::query()->with('checks')->where('user_id', $user->id)->whereKeyNot($membership->id)->where('status', 'waiting')->get()->map(fn (Membership $one): array => ['id' => $one->id, 'role' => $one->role->label(), 'sentAt' => $one->checks->last()?->created_at->toIso8601String()]),
            'before' => $before === null ? null : [...$before->only(['abn', 'licence_number', 'licence_state', ...array_keys(AgentLinks::FIELDS)]), 'licence_expires_on' => $before->licence_expires_on?->toDateString()],
            'last' => $last === null ? null : [
                'status' => $last->status, 'reason' => $last->reason, 'sentAt' => $last->created_at->toIso8601String(),
                'businessName' => $last->business_name, 'tradingName' => $last->trading_name, 'title' => $last->title, 'abn' => $last->abn, 'licenceNumber' => $last->licence_number, 'licenceState' => $last->licence_state, 'licenceEnds' => $last->licence_expires_on?->toDateString(),
                'links' => $last->only(array_keys(AgentLinks::FIELDS)),
                'documents' => $last->documents->map(fn (CheckDocument $file): array => ['id' => $file->id, 'kind' => $file->kind, 'name' => $file->name]),
            ],
            'fields' => $membership->role->needsLicence() ? Field::options() : [], 'worksIn' => AgentProfile::query()->find($user->id)->works_in ?? [],
            'needsPortal' => AgentLinks::needsPortal($membership->role), 'registers' => $membership->role->needsLicence() ? array_map(fn (array $one): string => $one[1], AgentLinks::REGISTERS) : (object) [],
            'states' => self::STATES, 'titles' => $membership->role === Role::Community ? self::titles() : [],
        ]);
    }

    /** @return list<string> what someone can be in a group; HQ keeps the list */
    public static function titles(): array
    {
        return array_values(array_unique(array_filter(array_map(trim(...), explode(',', (string) app(Settings::class)->get('people.group-titles'))))));
    }

    public function agencies(Request $request, #[CurrentUser] User $user, AgencyRequests $requests): JsonResponse
    {
        return response()->json($requests->find($request->string('q')->limit(80, '')->toString(), $user->id));
    }

    public function agency(Request $request, #[CurrentUser] User $user, AgencyRequests $requests, int $id): RedirectResponse
    {
        $request = $requests->ask($this->own($user, $id), (int) $request->validate(['agency' => ['required', 'integer']])['agency']);

        return back()->with('message', "We asked {$request->agency->name}. You hear from us when they answer.");
    }

    public function noAgency(#[CurrentUser] User $user, int $id): RedirectResponse
    {
        AgencyRequest::query()->where(['membership_id' => $this->own($user, $id)->id, 'status' => 'waiting'])->delete();

        return back()->with('message', 'Taken back.');
    }

    public function abn(Request $request, AbnRegister $register): JsonResponse
    {
        $abn = Abn::tidy($request->string('abn')->toString());

        return response()->json(['valid' => $abn !== null, 'result' => $abn === null ? null : $register->look($abn)]);
    }

    public function store(Request $request, #[CurrentUser] User $user, Checks $checks, int $id): RedirectResponse
    {
        $membership = $this->own($user, $id);
        abort_if($membership->status === RoleContext::STOPPED, 403, RoleContext::STOPPED_WORDS);

        if ($membership->agency_id === null && in_array($membership->role, AgencyRequests::ROLES, true) && app(RoleRules::class)->throughAgency() && ! AgencyRequest::query()->where(['membership_id' => $membership->id, 'status' => 'waiting'])->exists()) {
            throw ValidationException::withMessages(['agency' => 'Choose your agency first. Its owner says yes, and then your role opens.']);
        }

        $licence = $membership->role->needsLicence();
        $named = in_array($membership->role, [Role::Agency, Role::Community, Role::Advertiser], true);
        $has = $this->has($membership, $request->input('licence_number'), $request->input('licence_expires_on'));
        $file = ['file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'];

        $request->merge(array_map(AgentLinks::tidy(...), $request->only(array_keys(AgentLinks::FIELDS))));

        $input = $request->validate([
            ...AgentLinks::rules($membership->role),
            'works_in' => [$licence ? 'required' : 'exclude', 'array', 'min:1', 'max:3'], 'works_in.*' => [Rule::enum(Field::class), 'distinct'],
            'business_name' => [$named ? 'required' : 'nullable', 'string', 'max:120'],
            'abn' => ['required', 'string', function (string $name, mixed $value, Closure $fail): void {
                Abn::tidy((string) $value) ?? $fail('This is not a real ABN. Its numbers do not fit together, so one of them is wrong.');
            }],
            'trading_name' => ['nullable', 'string', 'max:120'], 'title' => [$membership->role === Role::Community ? 'required' : 'nullable', 'string', 'max:80', 'not_regex:/\d/'],
            'licence_number' => [$licence ? 'required' : 'nullable', 'string', 'max:40'],
            'licence_state' => [$licence ? 'required' : 'nullable', Rule::in(self::STATES)],
            'licence_expires_on' => [$licence ? 'required' : 'nullable', 'date_format:Y-m-d', 'after:today'],
            'licence' => [$licence && ! $has['licence'] ? 'required' : 'nullable', ...$file],
            'proof' => [$membership->role === Role::Community && ! $has['proof'] ? 'required' : 'nullable', ...$file],
            'id' => ['nullable', ...$file],
        ], ['mimes' => 'Use a PDF or a photo.', 'max.file' => 'Use a file under 10 MB.', 'after' => 'This licence has ended. Enter the new date.', 'required' => 'Please fill this in.', 'works_in.required' => 'Choose one or more.']);

        $taken = $checks->taken($membership, (string) Abn::tidy($input['abn']), $input['licence_number'] ?? null, $input['licence_state'] ?? null);
        $taken === [] || throw ValidationException::withMessages($taken);

        if (isset($input['works_in'])) {
            AgentProfile::query()->updateOrCreate(['user_id' => $user->id], ['works_in' => array_values($input['works_in'])]);
        }

        $files = array_filter(['licence' => $request->file('licence'), 'proof' => $request->file('proof'), 'id' => $request->file('id')], fn ($one): bool => $one instanceof UploadedFile);
        $check = $checks->send($membership, [
            'business_name' => $input['business_name'] ?? null, 'trading_name' => $input['trading_name'] ?? null, 'title' => $input['title'] ?? null, 'abn' => (string) Abn::tidy($input['abn']),
            'licence_number' => $input['licence_number'] ?? null, 'licence_state' => $input['licence_state'] ?? null, 'licence_expires_on' => $input['licence_expires_on'] ?? null,
            'register_link' => $input['register_link'] ?? null, 'portal_link' => $input['portal_link'] ?? null, 'website_link' => $input['website_link'] ?? null,
        ], $files);

        return redirect($membership->refresh()->status === 'active' ? '/dashboard' : "/checks/{$membership->id}")->with('message', $membership->refresh()->status === 'active' ? 'You are approved.' : 'Sent. We will email you when it is checked.');
    }

    public function document(#[CurrentUser] User $user, CurrentRole $current, Documents $documents, Audit $audit, Request $request, string $id): HttpResponse
    {
        $document = CheckDocument::query()->with('check.membership')->findOrFail($id);
        $approver = $current->get()?->can(StaffArea::Approvals) ?? false;
        abort_unless($approver || $document->check->membership->user_id === $user->id, 404);

        if ($approver) {
            $audit->record('document.opened', 'user:'.$document->check->membership->user_id, after: ['kind' => $document->kind]);
        }

        return $documents->open($document, $request->boolean('look'));
    }

    /**
     * Files that we have from the last time, for the same licence. They are not asked for twice.
     *
     * @return array{licence: bool, proof: bool}
     */
    private function has(Membership $membership, mixed $number, mixed $ends): array
    {
        $last = $membership->checks()->with('documents')->latest('id')->first();
        $kinds = $last?->documents->pluck('kind')->all() ?? [];
        $isSame = $last !== null && trim((string) (is_string($number) ? $number : '')) === (string) $last->licence_number && $ends === $last->licence_expires_on?->toDateString();

        return ['licence' => $isSame && in_array('licence', $kinds, true), 'proof' => in_array('proof', $kinds, true)];
    }

    private function own(User $user, int $id): Membership
    {
        $membership = Membership::query()->with('agency')->where('user_id', $user->id)->where('status', '<>', 'ended')->findOrFail($id);
        abort_unless($membership->role->needsAbn(), 404);

        return $membership;
    }
}
