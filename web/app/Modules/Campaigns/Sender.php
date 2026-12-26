<?php

declare(strict_types=1);

namespace App\Modules\Campaigns;

use App\Models\User;
use App\Modules\Groups\Contracts\GroupAccounts;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Modules\People\Contracts\PublicPeople;
use App\Modules\People\Contracts\Signatures;
use App\Modules\Search\Contracts\HomeLists;
use App\Platform\Features\Features;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Moments\Moment;
use App\Platform\Moments\Owner;
use App\Platform\Moments\ProvidesMoments;
use App\Platform\Settings\Settings;
use App\Platform\Support\HomeTime;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Finds out for whom today is the day, and writes to them once, in the name of their agent. */
final class Sender
{
    /** One a day and three a week for one person, whoever in the agency switched them on. */
    private const A_WEEK = 3;

    /** By the clock of the person who reads it. */
    private const FROM = 9;

    private const TO = 19;

    /** @var array<string, ProvidesMoments>|null */
    private ?array $sources = null;

    public function __construct(private readonly ModuleRegistry $modules, private readonly Container $container, private readonly Features $features, private readonly Settings $settings, private readonly Messenger $messenger, private readonly Signatures $signatures, private readonly AgencyDirectory $directory, private readonly PublicPeople $people, private readonly HomeLists $homes, private readonly GroupAccounts $groups) {}

    /** @return string|null why nothing can go out, in words for the page */
    public function problem(Owner $owner): ?string
    {
        return match (true) {
            trim((string) $this->settings->get('campaigns.advice')) === '' => 'Campaigns open when SRE has approved the words. You can look at everything now.',
            ! $this->messenger->canEmail() => 'Email is not on yet. Nothing goes out until SRE switches it on.',
            $owner->agencyId !== null && ($this->directory->business($owner->agencyId)['abn'] ?? null) === null => 'Add the ABN of your agency first. The law asks for it under each email.',
            default => null,
        };
    }

    public function source(string $campaign): ?ProvidesMoments
    {
        if ($this->sources === null) {
            $this->sources = [];

            foreach ($this->modules->all() as $module) {
                if ($module->moments() !== null && ($module->isCore() || $this->features->enabled($module->switchKey(), null))) {
                    $source = $this->container->make($module->moments());
                    $this->sources += array_fill_keys($source->campaigns(), $source);
                }
            }
        }

        return $this->sources[$campaign] ?? null;
    }

    /** @return int how many went out */
    public function run(CarbonImmutable $now): int
    {
        $sent = 0;
        $day = $now->setTimezone('Australia/Melbourne');
        $on = Runs::query()->where('is_on', true)->get()->groupBy('campaign');

        // The order of the list, so a birthday comes before news about a sale. An agent comes before the agency, so their own line stands in it.
        foreach (Catalogue::all() as $campaign) {
            foreach ($on->get($campaign->key, collect())->sortBy(fn (Runs $one): int => $one->agency_id !== null && $one->user_id === null ? 1 : 0) as $run) {
                $owner = new Owner($run->agency_id, $run->user_id);

                if ($this->problem($owner) === null) {
                    $sent += rescue(fn (): int => $this->campaign($campaign, $run, $owner, $day, $now), 0);
                }
            }
        }

        return $sent;
    }

    private function campaign(Campaign $campaign, Runs $run, Owner $owner, CarbonImmutable $day, CarbonImmutable $now): int
    {
        $source = $this->source($campaign->key);
        $sent = 0;

        foreach ($source?->due($campaign->key, $owner, $day) ?? [] as $one) {
            $hour = $now->setTimezone(HomeTime::zone($one->state))->hour;

            if ($hour < self::FROM || $hour >= self::TO || ! $this->may($owner, $campaign, $one)) {
                continue;
            }

            $token = Str::random(40);
            // The first to write this line sends it. A second server, or a second try, finds the line there.
            $isFirst = DB::table('campaign_sends')->insertOrIgnore(['scope' => $owner->scope(), 'campaign' => $campaign->key, 'occasion' => mb_substr($one->occasion, 0, 80), 'person' => self::person($one->email), 'agent_id' => $one->agentId, 'token' => $token, 'link' => $one->link, 'sent_at' => $now]) === 1;

            if ($isFirst) {
                $this->messenger->email($one->email, $this->letter($campaign, $one, $owner, $run->own, $token));
                $source->sent($campaign->key, $one);
                $sent++;
            }
        }

        return $sent;
    }

    private function may(Owner $owner, Campaign $campaign, Moment $one): bool
    {
        $person = self::person($one->email);

        if (DB::table('campaign_stops')->where(['scope' => $owner->scope(), 'person' => $person])->exists()) {
            return false;
        }

        $sent = DB::table('campaign_sends')->where(['scope' => $owner->scope(), 'person' => $person])->where('sent_at', '>', now()->subDays(7))->pluck('sent_at')->map(fn (mixed $at): CarbonImmutable => CarbonImmutable::parse((string) $at));

        return $campaign->isFirst || ($sent->count() < self::A_WEEK && ! $sent->contains(fn (CarbonImmutable $at): bool => $at->gt(now()->subHours(20))));
    }

    /**
     * @param  array<string, ProvidesMoments>  $sources
     * @return list<ProvidesMoments>
     */
    private static function each(array $sources): array
    {
        return array_values(array_combine(array_map(fn (ProvidesMoments $one): string => $one::class, $sources), $sources));
    }

    /** Tells every part, so their own lists say no too. */
    public function stopped(Owner $owner, string $person): void
    {
        $this->source('');

        foreach (self::each($this->sources ?? []) as $source) {
            rescue(fn () => $source->stopped($owner, fn (string $email): bool => hash_equals($person, self::person($email))));
        }
    }

    public static function person(string $email): string
    {
        return hash_hmac('sha256', Str::lower(trim($email)), (string) config('app.key'));
    }

    /** @param string|null $token null for a test to oneself */
    public function letter(Campaign $campaign, Moment $one, Owner $owner, ?string $own, ?string $token): Letter
    {
        $signer = $one->agentId ?? $owner->userId ?? ($owner->agencyId === null ? null : $this->directory->owner($owner->agencyId));
        $group = $owner->agencyId === null && $signer !== null ? $this->groups->business($signer) : null;
        // A group is no person, so it signs with its name only.
        $signature = $signer === null || $group !== null ? null : $this->signatures->of($signer);
        $names = $this->names($owner, $signer);
        $fill = fn (string $words): string => (string) preg_replace('/\{[a-z]+\}/', '', strtr($words, ['{first}' => $one->firstName, '{agency}' => $names['company'], ...array_combine(array_map(fn (string $key): string => "{{$key}}", array_keys($one->marks)), array_values($one->marks))]));
        $brand = $owner->agencyId === null ? null : ($this->people->agencies([$owner->agencyId])[$owner->agencyId] ?? null);
        $logo = $owner->isSre() ? '/brand/email-logo.png' : ($brand['logo'] ?? $signature['logo'] ?? null);

        return new Letter(
            $fill($campaign->subject), $fill($campaign->title), $one->firstName, array_map($fill, $campaign->lines),
            button: $one->link === null ? null : $campaign->button, link: $one->link === null ? null : ($token === null ? $one->link : url("/campaigns/go/{$token}")),
            items: $this->cards($one->homes), stop: $token === null ? null : url("/campaigns/stop/{$token}"), replyTo: $names['reply'], signature: $signature,
            house: ['from' => $names['from'], 'company' => $names['company'], 'abn' => $names['abn'], 'logo' => $logo === null ? null : url($logo), 'colour' => $brand['colour'] ?? '#0d6efd', 'own' => $own === null || trim($own) === '' ? null : trim($own), 'stopNow' => $token === null ? null : url("/campaigns/stop/{$token}"), 'pixel' => $token === null ? null : url("/campaigns/seen/{$token}.gif")],
        );
    }

    /** @return array{from: string, reply: string|null, company: string, abn: string|null} */
    public function names(Owner $owner, ?int $signer): array
    {
        $person = $signer === null ? null : User::query()->find($signer);
        $group = $owner->agencyId === null && $signer !== null ? $this->groups->business($signer) : null;
        $business = $owner->agencyId === null ? $group : $this->directory->business($owner->agencyId);
        $company = $business['name'] ?? $person->name ?? (string) $this->settings->get('messages.company');
        $own = DB::table('campaign_names')->where(['agency_id' => $owner->agencyId, 'user_id' => $signer])->first() ?? DB::table('campaign_names')->where(['agency_id' => $owner->agencyId, 'user_id' => null])->first();

        return ['from' => $own->from_name ?? ($person === null || $business === null || $group !== null ? $company : "{$person->firstName()} at {$company}"), 'reply' => $own->reply_to ?? ($owner->isSre() ? (string) $this->settings->get('messages.support-email') : ($group === null ? $person?->email : ($this->groups->managers((int) $signer)[0]->email ?? null))), 'company' => $company, 'abn' => ($abn = $business['abn'] ?? null) === null ? null : (string) preg_replace('/^(\d{2})(\d{3})(\d{3})(\d{3})$/', '$1 $2 $3 $4', $abn)];
    }

    /**
     * @param  list<int>  $homes
     * @return list<array{title: string, text: string, link: string, photo: string|null}>
     */
    private function cards(array $homes): array
    {
        return array_map(fn (array $one): array => ['title' => (string) $one['address'], 'text' => implode(', ', array_filter([(string) $one['price'], ($one['beds'] ?? null) ? "{$one['beds']} bed" : null, ($one['baths'] ?? null) ? "{$one['baths']} bath" : null])), 'link' => url("/property/{$one['slug']}"), 'photo' => is_string($photo = $one['photos'][0] ?? null) ? url($photo) : null], $homes === [] ? [] : $this->homes->some($homes));
    }
}
