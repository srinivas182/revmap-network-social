<?php

declare(strict_types=1);

namespace App\Modules\Adverts;

use App\Models\User;
use App\Modules\Leads\Contracts\LeadFacts;
use App\Platform\Features\Features;
use App\Platform\Helper\Made;
use App\Platform\Helper\ProvidesHelp;
use App\Platform\Helper\Sign;
use App\Platform\Helper\Topic;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** For a local business: which advert needs other words, and where to go next. */
final readonly class AdvertsHelp implements ProvidesHelp
{
    public function __construct(private Features $features, private LeadFacts $leads, private Where $where) {}

    public function signs(User $user, RoleContext $role): array
    {
        $mine = $this->isFor($user, $role) ? $this->live($user) : new Collection;
        $sums = DB::table('advert_days')->whereIn('advert_id', $mine->modelKeys())->where('day', '>=', today()->subDays(29)->toDateString())->selectRaw('advert_id, sum(views) as views, sum(clicks) as clicks')->groupBy('advert_id')->get()->keyBy('advert_id');
        $facts = $this->leads->ofAdverts(array_values($mine->modelKeys()));
        $signs = [];

        // One advert in many postcodes is one thing to do.
        foreach ($mine->groupBy(fn (Advert $one): string => $one->campaign ?? "one-{$one->id}") as $some) {
            $one = $some->firstOrFail();
            $views = (int) $some->sum(fn (Advert $each): int => (int) ($sums->get($each->id)->views ?? 0));
            $clicks = (int) $some->sum(fn (Advert $each): int => (int) ($sums->get($each->id)->clicks ?? 0));
            $leads = (int) $some->sum(fn (Advert $each): int => $facts[$each->id]['leads'] ?? 0);

            if ($views >= 300 && $clicks * 100 < $views) {
                $signs[] = new Sign("advert.{$one->id}.words", 'Many people see this advert, and few open it', "Say what someone gets, in the first five words of \"{$one->title}\". You can change it for free.", [['Seen in 30 days', number_format($views)], ['Opened', number_format($clicks)]], '/my-adverts', 'Change the words', 'warn', 3);
            } elseif ($leads >= 3) {
                $signs[] = new Sign("advert.{$one->id}.works", 'This advert brings people', "\"{$one->title}\" does well. The same words can work in a postcode next to it.", [['Leads', (string) $leads], ['Opened in 30 days', number_format($clicks)]], "/my-adverts/new?again={$one->id}", 'Add postcodes', 'good', 4);
            }
        }

        return $signs;
    }

    public function topics(User $user, RoleContext $role): array
    {
        return $this->isFor($user, $role) ? [new Topic('advert.where', 'Where should I advertise?', 'Postcodes with many homes and a free place', fn (): Made => $this->places($user))] : [];
    }

    private function places(User $user): Made
    {
        $best = $this->where->best(5, not: array_values($this->live($user)->pluck('postcode')->unique()->all()));

        if ($best === []) {
            return new Made('There is no free place in a new postcode now. You can wait for one on the page of your adverts.', links: [['label' => 'My adverts', 'href' => '/my-adverts']]);
        }

        $lines = array_map(fn (array $one): string => "- {$one['postcode']} {$one['suburb']}: {$one['homes']} ".($one['homes'] === 1 ? 'home' : 'homes').' on the site, '.($one['sharing'] === 0 ? 'you would be alone' : "you would share with {$one['sharing']}").', from $'.number_format($one['price'] / 100, 2).' for a month', $best);

        return new Made("The most homes on the site, with a place for you:\n".implode("\n", $lines)."\n\nMore homes means more people who move. How many will ask you, nobody can say before.", 'Say in at most five short lines where this local business could start and why, with the postcodes and numbers. Never say how many customers it brings.', words: 110, links: array_map(fn (array $one): array => ['label' => "Start in {$one['postcode']}", 'href' => "/my-adverts/new?postcode={$one['postcode']}&spot={$one['spot']}"], array_slice($best, 0, 3)));
    }

    /** @return Collection<int, Advert> */
    private function live(User $user): Collection
    {
        return Advert::query()->where(['user_id' => $user->id, 'status' => 'live'])->whereNull('paused_at')->where('is_resting', false)->where('starts_on', '<=', today())->where('ends_on', '>=', today())->orderBy('id')->get();
    }

    private function isFor(User $user, RoleContext $role): bool
    {
        return $role->role === Role::Advertiser && $this->features->enabled('billing.on', $user);
    }
}
