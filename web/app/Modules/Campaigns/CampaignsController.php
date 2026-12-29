<?php

declare(strict_types=1);

namespace App\Modules\Campaigns;

use App\Models\User;
use App\Modules\Groups\Contracts\GroupAccounts;
use App\Modules\Messages\Contracts\Messenger;
use App\Platform\Audit\Audit;
use App\Platform\Features\Features;
use App\Platform\Moments\Moment;
use App\Platform\Moments\Owner;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Roles\StaffArea;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final readonly class CampaignsController
{
    public function __construct(private CurrentRole $current, private Sender $sender, private Features $features, private Audit $audit, private GroupAccounts $groups) {}

    public function index(#[CurrentUser] User $user): Response
    {
        $role = $this->role();
        $owner = $this->owner($user, $role);
        $mine = $this->campaigns($role);
        $runs = Runs::query()->where(['agency_id' => $owner->agencyId, 'user_id' => $owner->userId])->get()->keyBy('campaign');
        // What the agency switched on goes for everyone in it.
        $agency = $owner->agencyId === null || $owner->userId === null ? [] : Runs::query()->where(['agency_id' => $owner->agencyId, 'user_id' => null, 'is_on' => true])->pluck('campaign')->all();
        $sends = fn () => DB::table('campaign_sends')->where('scope', $owner->scope())->when($owner->agencyId !== null && $owner->userId !== null, fn ($query) => $query->where('agent_id', $user->id));
        $month = $sends()->where('sent_at', '>=', now()->subDays(30))->selectRaw('campaign, count(*) as sent, count(opened_at) as opened, count(clicked_at) as clicked')->groupBy('campaign')->get()->keyBy('campaign');
        $days = $sends()->where('sent_at', '>=', today()->subDays(13))->selectRaw('sent_at::date as day, count(*) as total')->groupBy('day')->pluck('total', 'day');
        $reach = Cache::remember("campaigns.reach.{$owner->scope()}.{$owner->userId}", 60, fn (): array => array_map(fn (Campaign $one): int => $this->sender->source($one->key)?->reach($one->key, $owner) ?? 0, $mine));
        $signer = $owner->agencyId === null ? $owner->userId : $user->id;
        $names = $this->sender->names($owner, $signer);
        $sample = $this->sender->letter(Catalogue::all()['birthday'], new Moment('', 'Ava', '', $signer), $owner, null, null);

        return Inertia::render('campaigns/index', [
            'groups' => array_map(fn (string $key, array $keys): array => ['key' => $key, 'title' => Catalogue::GROUPS[$key][0], 'words' => Catalogue::GROUPS[$key][1], 'mails' => array_map(fn (Campaign $one): array => [
                'key' => $one->key, 'name' => $one->name, 'when' => $one->when, 'who' => $one->who, 'icon' => $one->icon, 'people' => $reach[$one->key] ?? 0, 'sent' => (int) ($month->get($one->key)->sent ?? 0), 'opened' => (int) ($month->get($one->key)->opened ?? 0),
                'on' => (bool) ($runs->get($one->key)->is_on ?? false), 'byAgency' => in_array($one->key, $agency, true), 'own' => $runs->get($one->key)?->own, ...$this->words($one, $names['company']),
            ], array_map(fn (string $one): Campaign => $mine[$one], $keys))], array_keys(Catalogue::for($role->role)), Catalogue::for($role->role)),
            'from' => ['name' => $names['from'], 'reply' => $names['reply'], 'company' => $names['company'], 'abn' => $names['abn'], 'logo' => $sample->house['logo'] ?? null, 'colour' => $sample->house['colour'] ?? '#0d6efd', 'signature' => $sample->signature],
            'numbers' => ['sent' => (int) $month->sum('sent'), 'opened' => (int) $month->sum('opened'), 'clicked' => (int) $month->sum('clicked'), 'stopped' => DB::table('campaign_stops')->where('scope', $owner->scope())->count(), 'may' => $reach === [] ? 0 : max($reach)],
            'days' => array_map(fn (int $ago): array => ['at' => $day = today()->subDays($ago)->toDateString(), 'total' => (int) ($days[$day] ?? 0)], range(13, 0)),
            'next' => $this->next($owner, array_values(array_filter($mine, fn (Campaign $one): bool => (bool) ($runs->get($one->key)->is_on ?? false)))),
            'problem' => $this->sender->problem($owner), 'friends' => in_array($role->role, [Role::Seller, Role::Buyer], true) ? $this->friends($user) : null, 'move' => $role->role === Role::Buyer ? $this->move($user) : null, 'isAgency' => $owner->agencyId !== null && $owner->userId === null, 'hasContacts' => in_array($role->role, [Role::Agent, Role::Agency, Role::Staff, Role::PropertyManager, Role::BuyersAgent, Role::Advertiser], true) && $this->features->enabled('module.contacts', $user), 'hasWorkflows' => $this->features->enabled('module.workflows', $user),
        ]);
    }

    public function switch(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $role = $this->role();
        $mine = $this->campaigns($role);
        $input = $request->validate(['campaigns' => ['required', 'array', 'min:1', 'max:40'], 'campaigns.*' => [Rule::in(array_keys($mine))], 'on' => ['required', 'boolean']]);
        $owner = $this->owner($user, $role);
        $problem = $input['on'] ? $this->sender->problem($owner) : null;
        $problem === null || throw ValidationException::withMessages(['on' => $problem]);

        foreach ($input['campaigns'] as $key) {
            Runs::query()->updateOrCreate(['agency_id' => $owner->agencyId, 'user_id' => $owner->userId, 'campaign' => $key], ['is_on' => (bool) $input['on'], 'by_user_id' => $user->id, ...($input['on'] ? ['turned_on_at' => now()] : [])]);
        }

        $this->audit->record($input['on'] ? 'campaigns.on' : 'campaigns.off', "user:{$user->id}", after: ['campaigns' => $input['campaigns']]);
        $name = count($input['campaigns']) === 1 ? $mine[$input['campaigns'][0]]->name : count($input['campaigns']).' campaigns';

        return back()->with('message', $input['on'] ? "On: {$name}. From now on it goes by itself." : "Off: {$name}. Nothing more goes out.");
    }

    public function own(#[CurrentUser] User $user, Request $request, string $campaign): RedirectResponse
    {
        $role = $this->role();
        abort_unless(isset($this->campaigns($role)[$campaign]), 404);
        // A link in someone's own line would look like a trick to a mailbox.
        $own = $request->validate(['own' => ['nullable', 'string', 'max:200', 'not_regex:#https?://|www\.#i']], ['own.not_regex' => 'Please write no link here.'])['own'] ?? null;
        $owner = $this->owner($user, $role);
        Runs::query()->updateOrCreate(['agency_id' => $owner->agencyId, 'user_id' => $owner->userId, 'campaign' => $campaign], ['own' => $own]);

        return back()->with('message', 'Saved.');
    }

    public function names(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $owner = $this->owner($user, $this->role());
        $input = $request->validate(['name' => ['required', 'string', 'max:60', 'not_regex:/[<>"@]/'], 'reply' => ['required', 'email:rfc,filter', 'max:190']], ['name.not_regex' => 'Use letters and numbers only.', 'reply.email' => 'This does not look like an email.']);
        DB::table('campaign_names')->where(['agency_id' => $owner->agencyId, 'user_id' => $owner->userId])->delete();
        DB::table('campaign_names')->insert(['agency_id' => $owner->agencyId, 'user_id' => $owner->userId, 'from_name' => $input['name'], 'reply_to' => $input['reply'], 'created_at' => now(), 'updated_at' => now()]);

        return back()->with('message', 'Saved. Every email from now on has it.');
    }

    /** The real email, to oneself. */
    public function test(#[CurrentUser] User $user, Request $request, Messenger $messenger, string $campaign): JsonResponse
    {
        $one = $this->campaigns($this->role())[$campaign] ?? abort(404);
        $messenger->canEmail() || throw ValidationException::withMessages(['test' => 'Email is not on yet.']);
        $own = $request->validate(['own' => ['nullable', 'string', 'max:200']])['own'] ?? null;
        $owner = $this->owner($user, $this->role());
        $messenger->email($user->email, $this->sender->letter($one, new Moment($user->email, $user->firstName(), 'test', $owner->agencyId === null ? null : $user->id, marks: self::SAMPLE), $owner, $own, null));

        return response()->json(['text' => "Sent to {$user->email}."]);
    }

    private const SAMPLE = ['home' => '12 High Street, Geelong', 'suburb' => 'Geelong', 'price' => '$795,000', 'years' => '3 years', 'people' => '148 people', 'views' => '212 times', 'season' => 'Happy New Year', 'until' => '30 June 2027', 'links' => '86', 'open' => 'Saturday, 10:00 am to 10:30 am', 'day' => 'Friday 12 February', 'address' => '12 High Street, Geelong VIC 3220'];

    /** @return array{subject: string, title: string, lines: list<string>, button: string|null} with a made-up person and home */
    private function words(Campaign $one, string $company): array
    {
        $marks = ['{first}' => 'Ava', '{agency}' => $company];

        foreach (self::SAMPLE as $key => $value) {
            $marks["{{$key}}"] = $value;
        }

        return ['subject' => strtr($one->subject, $marks), 'title' => strtr($one->title, $marks), 'lines' => array_map(fn (string $line): string => strtr($line, $marks), $one->lines), 'button' => $one->button];
    }

    /**
     * @param  list<Campaign>  $on
     * @return list<array{day: string, name: string, people: int}> the next seven days, as far as the dates say
     */
    private function next(Owner $owner, array $on): array
    {
        return Cache::remember("campaigns.next.{$owner->scope()}.{$owner->userId}.".md5(implode(',', array_map(fn (Campaign $one): string => $one->key, $on))), 60, function () use ($owner, $on): array {
            $found = [];
            $today = CarbonImmutable::now('Australia/Melbourne')->startOfDay();

            for ($ahead = $today->isSameDay(now('Australia/Melbourne')) && now('Australia/Melbourne')->hour >= 19 ? 1 : 0; $ahead <= 7 && count($found) < 8; $ahead++) {
                foreach ($on as $one) {
                    $people = 0;

                    foreach ($this->sender->source($one->key)?->due($one->key, $owner, $today->addDays($ahead)) ?? [] as $_) {
                        $people++;
                    }

                    $people > 0 && $found[] = ['day' => $ahead === 0 ? 'Today' : ($ahead === 1 ? 'Tomorrow' : $today->addDays($ahead)->format('D j M')), 'name' => $one->name, 'people' => $people];
                }
            }

            return array_slice($found, 0, 8);
        });
    }

    /** @return list<array{id: int, name: string, email: string, said: string}> */
    private function friends(User $user): array
    {
        return array_values(Friend::query()->where('user_id', $user->id)->orderBy('id')->get()->map(fn (Friend $one): array => ['id' => $one->id, 'name' => $one->name, 'email' => $one->email, 'said' => $one->said_no_at !== null ? 'no' : ($one->said_yes_at !== null ? 'yes' : 'asked')])->all());
    }

    /** @return array{day: string, address: string}|null */
    private function move(User $user): ?array
    {
        $row = DB::table('campaign_moves')->where('user_id', $user->id)->first();

        return $row === null ? null : ['day' => (string) $row->moves_on, 'address' => Crypt::decryptString((string) $row->address)];
    }

    /** The owner and the office act for the whole agency; an agent for their own people. */
    private function owner(User $user, RoleContext $role): Owner
    {
        if ($role->role === Role::Admin) {
            return new Owner(null, null);
        }

        // Two managers look after a group. They share its campaigns.
        if ($role->role === Role::Community) {
            return new Owner(null, $this->groups->managed($user->id)[0] ?? $user->id);
        }

        return new Owner($role->agencyId, $role->agencyId !== null && in_array($role->role, [Role::Agency, Role::Staff], true) ? null : $user->id);
    }

    private function role(): RoleContext
    {
        $role = $this->current->get();

        return $role !== null && $role->status === 'active' && Catalogue::for($role->role) !== [] && ($role->role !== Role::Admin || $role->can(StaffArea::Pages)) ? $role : abort(404);
    }

    /** @return array<string, Campaign> */
    private function campaigns(RoleContext $role): array
    {
        $keys = array_merge(...array_values(Catalogue::for($role->role)));

        return array_intersect_key(Catalogue::all(), array_flip($keys));
    }
}
