<?php

declare(strict_types=1);

namespace App\Modules\Launch;

use App\Models\User;
use App\Modules\Listings\Contracts\IncomingListing;
use App\Modules\Listings\Contracts\ListingIntake;
use App\Modules\People\Contracts\Arrivals;
use App\Platform\Audit\Audit;
use App\Platform\Roles\Role;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

/**
 * Brings members, agencies and homes from the old website. A practice does all of it and then takes it back,
 * so the counts are real. Nobody gets an email, and a second run does nothing twice.
 */
final class Move
{
    /** @var array<string, array<string, int>> old, moved, here and left for each kind */
    private array $counts = [];

    /** @var array<string, int> why something stayed behind => how often */
    private array $problems = [];

    /** @var list<array{kind: string, old: string, new: string, link: string|null}> */
    private array $samples = [];

    public function __construct(private readonly OldSite $old, private readonly Arrivals $arrivals, private readonly ListingIntake $listings, private readonly OldLinks $links, private readonly Audit $audit) {}

    /** @return array{counts: array<string, array<string, int>>, problems: array<string, int>, samples: list<array{kind: string, old: string, new: string, link: string|null}>, ok: bool} */
    public function run(bool $isReal): array
    {
        $this->counts = array_fill_keys(['people', 'agencies', 'homes'], ['old' => 0, 'moved' => 0, 'here' => 0, 'left' => 0]);
        $this->problems = $this->samples = [];

        try {
            DB::transaction(function () use ($isReal): void {
                $this->people();
                $this->homes();
                $isReal && $this->audit->record('launch.moved', 'old-site', after: array_map(fn (array $one): int => $one['moved'], $this->counts), reason: 'Moved from the old website');

                if (! $isReal) {
                    throw new PracticeOver;
                }
            });
        } catch (PracticeOver) {
            // All of it worked, and none of it stays.
        }

        arsort($this->problems);
        $ok = collect($this->counts)->every(fn (array $one): bool => $one['old'] === $one['moved'] + $one['here'] + $one['left']);
        DB::table('launch_moves')->insert(['is_real' => $isReal, 'ok' => $ok, 'counts' => json_encode($this->counts, JSON_THROW_ON_ERROR), 'problems' => json_encode($this->problems, JSON_THROW_ON_ERROR), 'samples' => json_encode($this->samples, JSON_THROW_ON_ERROR), 'created_at' => now()]);

        return ['counts' => $this->counts, 'problems' => $this->problems, 'samples' => $this->samples, 'ok' => $ok];
    }

    private function people(): void
    {
        $people = $this->old->people();
        $profiles = $this->old->agencies();
        $known = DB::table('moved')->where('kind', 'person')->pluck('new_id', 'old_id');
        $agencies = DB::table('moved')->where('kind', 'agency')->pluck('new_id', 'old_id');
        $made = [];

        // Who runs an agency comes first, so the people who work there find it.
        foreach ($people->sortByDesc(fn (stdClass $one): int => Translate::role($one) === Role::Agency ? 1 : 0) as $one) {
            $this->count('people', 'old');
            $role = Translate::role($one);
            $email = Str::lower(trim((string) $one->email));
            $why = match (true) {
                isset($known[$one->id]) => 'here',
                $role === null => 'The team of the old website gets access by hand',
                filter_var($email, FILTER_VALIDATE_EMAIL) === false => 'No email that works',
                $one->account_status === 'suspended' || (int) $one->status !== 1 => 'The old account was closed or stopped',
                default => null,
            };

            if ($why !== null) {
                $why === 'here' ? $this->count('people', 'here') : $this->leave('people', $why);

                if ($why === 'here' && isset($agencies[$one->id])) {
                    $this->count('agencies', 'old');
                    $this->count('agencies', 'here');
                }

                continue;
            }

            if ((float) $one->wallet_balance > 0 || (float) $one->held_balance > 0) {
                $this->note('Has money in the old wallet. Nothing is moved: pay it out there first');
            }

            $user = User::query()->where('email', $email)->first();
            $isNew = $user === null;

            if ($user === null) {
                $user = new User(['name' => mb_substr(trim("{$one->name} {$one->surname}") ?: Str::before($email, '@'), 0, 120), 'email' => $email]);
                $user->forceFill(['created_at' => $one->created_at ?? now(), 'phone' => null])->save();
            }

            $profile = $profiles->get($one->id);
            $business = $role === Role::Agency ? ['name' => mb_substr(trim((string) ($profile->company_name ?? $one->agency_name ?: $one->company_name)) ?: $user->name, 0, 120), 'abn' => Translate::abn($profile->company_abn ?? $one->company_abn)] : null;
            $own = $this->arrivals->arrive($user, $role, $one->agency_id === null ? null : ($agencies[$one->agency_id] ?? null), $business);
            $known[$one->id] = $made[$one->id] = $user->id;
            $this->keep('person', (int) $one->id, $user->id);
            $this->count('people', $isNew ? 'moved' : 'here');
            $this->sample('person', "{$one->name} {$one->surname}, ".($one->role ?? 'no role'), "{$user->name}, {$role->label()}", null, 6);
            $one->promoter_code === null || trim((string) $one->promoter_code) === '' || $this->links->add("/register/{$one->promoter_code}", 'person', $user->id);
            $role === Role::Agent && $this->links->add("/agent/{$one->id}", 'agent', $user->id);

            if ($own !== null) {
                $agencies[$one->id] = $own;
                $this->keep('agency', (int) $one->id, $own);
                $this->count('agencies', 'old');
                $this->count('agencies', 'moved');
                $this->links->add("/agency-details/{$one->id}", 'agency', $own);
                $profile === null || $this->links->add("/agency/{$profile->id}", 'agency', $own);
                $this->sample('agency', (string) ($profile->company_name ?? $one->agency_name), $business['name'] ?? '', null, 6);
            }
        }

        // Who introduced whom stays, also when that person came later in the list.
        foreach ($people as $one) {
            isset($made[$one->id], $known[$one->affiliate_id]) && $known[$one->affiliate_id] !== $made[$one->id] && User::query()->whereKey($made[$one->id])->whereNull('introduced_by')->update(['introduced_by' => $known[$one->affiliate_id]]);
        }
    }

    private function homes(): void
    {
        $people = DB::table('moved')->where('kind', 'person')->pluck('new_id', 'old_id');
        $agencies = DB::table('moved')->where('kind', 'agency')->pluck('new_id', 'old_id');
        $known = DB::table('moved')->where('kind', 'home')->pluck('new_id', 'old_id');
        $roles = $this->old->people()->pluck('agency_id', 'id');

        foreach ($this->old->homes() as $one) {
            $this->count('homes', 'old');
            $agent = (int) ($one->agent_id ?: $one->created_by);
            $agency = $agencies[$one->agency_id] ?? $agencies[$roles[$agent] ?? 0] ?? $agencies[$agent] ?? null;
            ['fields' => $fields, 'notes' => $notes] = Translate::home($one);
            $place = isset($fields['suburb']) ? trim("{$fields['suburb']} ".($fields['state'] ?? '').' '.($fields['postcode'] ?? '')) : null;
            $old = '/property/'.trim((string) $one->slug);
            $why = match (true) {
                isset($known[$one->id]) => 'here',
                in_array($one->status, ['Deleted', 'Under Application'], true) => 'Deleted or never finished',
                $agency === null => 'Its agency did not come',
                ! isset($fields['suburb'], $fields['state'], $fields['postcode']) => 'No whole address',
                in_array($one->status, ['Sold', 'Leased'], true) && $one->approve_by_admin !== 'approved' => 'Sold or let, but SRE never approved it',
                default => null,
            };

            if ($why !== null) {
                $why === 'here' ? $this->count('homes', 'here') : $this->leave('homes', $why);
                // The link still leads somewhere useful.
                $why === 'here' || trim((string) $one->slug) === '' || $this->links->add($old, 'home', null, $place);

                continue;
            }

            $status = match ($one->status) {
                'Sold' => 'sold', 'Leased' => 'let', default => null
            };
            // Whatever was for sale comes as a draft. The agent looks at it here, or their CRM takes it over.
            $answer = $this->listings->receive(new IncomingListing(
                (int) $agency, "old-{$one->id}", CarbonImmutable::parse($one->created_at ?? now()), hash('sha256', (string) json_encode($fields)),
                [...$fields, ...($status === null ? [] : ['status' => $status]), ...(isset($people[$agent]) ? ['agent_id' => (int) $people[$agent]] : [])],
                array_map(fn (string $url): array => ['kind' => 'photo', 'url' => $url, 'version' => 'old'], $this->old->photos((int) $one->id)), null, $notes, $status === null, 'old',
            ));

            if ($answer['id'] === null) {
                $this->leave('homes', 'We could not read it');

                continue;
            }

            $this->keep('home', (int) $one->id, $answer['id']);
            $this->count('homes', $answer['result'] === 'new' ? 'moved' : 'here');
            trim((string) $one->slug) === '' || $this->links->add($old, 'home', $answer['id'], $place);
            $address = trim(($fields['unit'] ?? '').' '.($fields['street_number'] ?? '').' '.($fields['street'] ?? '').", {$place}", ' ,');
            $this->sample('home', "{$one->title} ({$one->status})", "{$address} (".($status ?? 'draft').')', '/admin/listings?search='.rawurlencode((string) ($fields['street'] ?? $fields['suburb'])), 10);
        }
    }

    private function keep(string $kind, int $old, int $new): void
    {
        DB::table('moved')->insertOrIgnore(['kind' => $kind, 'old_id' => $old, 'new_id' => $new, 'created_at' => now()]);
    }

    private function count(string $what, string $column): void
    {
        $this->counts[$what][$column]++;
    }

    private function leave(string $what, string $why): void
    {
        $this->count($what, 'left');
        $this->note($why);
    }

    private function note(string $why): void
    {
        $this->problems[$why] = ($this->problems[$why] ?? 0) + 1;
    }

    private function sample(string $kind, string $old, string $new, ?string $link, int $most): void
    {
        count(array_filter($this->samples, fn (array $one): bool => $one['kind'] === $kind)) < $most && $this->samples[] = ['kind' => $kind, 'old' => trim($old), 'new' => $new, 'link' => $link];
    }
}
