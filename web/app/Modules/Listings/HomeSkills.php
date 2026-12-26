<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Platform\Answers\Asker;
use App\Platform\Answers\Found;
use App\Platform\Roles\Permission;
use App\Platform\Roles\Role;
use App\Platform\Skills\Done;
use App\Platform\Skills\NotClear;
use App\Platform\Skills\ProvidesSkills;
use App\Platform\Skills\Skill;
use App\Platform\Skills\Wish;
use Illuminate\Database\Eloquent\Builder;

/** "Show my active listings". What a home says is changed on its own page, where people see all of it. */
final readonly class HomeSkills implements ProvidesSkills
{
    public function skills(Asker $asker): array
    {
        $states = implode(', ', array_map(fn (Status $one): string => $one->value, Status::cases()));

        return $this->may($asker) ? [new Skill('homes.look', 'Show the homes that they sell or let themselves. "Show my active listings"', ['status' => "one of: {$states}; only if they say it", 'words' => 'a street or suburb, if they say one'], false)] : [];
    }

    public function hear(string $words, Asker $asker): ?Wish
    {
        if (! $this->may($asker) || preg_match('/\b(my|our|how many|show|list|which)\b.*\b(listings|properties)\b|\b(my|our) homes\b|\b(which|how many|what) homes (are|is|do we have|do i have)\b/i', $words) !== 1 || preg_match('/\b(how (do|can|to)|cost|price|create|add|under (?!offer)|bed|report)\b/i', $words) === 1) {
            return null;
        }

        return new Wish('homes.look', ['status' => match (true) {
            preg_match('/\bdrafts?\b/i', $words) === 1 => 'draft', preg_match('/\bsold\b/i', $words) === 1 => 'sold', preg_match('/\bunder offer\b/i', $words) === 1 => 'under_offer', preg_match('/\b(let|leased|rented)\b/i', $words) === 1 => 'let', preg_match('/\bearly\b/i', $words) === 1 => 'early_access',
            preg_match('/\bcoming soon\b/i', $words) === 1 => 'coming_soon', preg_match('/\bwithdrawn\b/i', $words) === 1 => 'withdrawn', preg_match('/\boff market\b/i', $words) === 1 => 'off_market', preg_match('/\b(active|live|on the site|for sale)\b/i', $words) === 1 => 'active', default => '',
        }]);
    }

    public function look(string $skill, array $said, Asker $asker): Found
    {
        $this->may($asker) && $asker->user !== null || throw new NotClear('Listings are not open for you in this role.');
        $status = Status::tryFrom($said['status'] ?? '');
        $like = '%'.addcslashes(trim($said['words'] ?? ''), '%_\\').'%';
        $mine = Listing::query()->ownedBy($asker->user, $asker->role)->when($like !== '%%', fn (Builder $query) => $query->where(fn (Builder $any) => $any->whereLike('street', $like)->orWhereLike('suburb', $like)->orWhereLike('postcode', $like)));
        $counts = (clone $mine)->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $some = (clone $mine)->when($status !== null, fn (Builder $query) => $query->where('status', $status?->value))->latest('updated_at')->orderByDesc('id')->limit(6)->get();
        $total = $status === null ? (int) $counts->sum() : (int) ($counts[$status->value] ?? 0);
        $name = $status === null ? '' : ' that '.($total === 1 ? 'is' : 'are').' '.mb_strtolower($status->label());

        return new Found($total === 0 ? 'You have no listings'.($status === null ? '' : ' that are '.mb_strtolower($status->label())).'.' : 'You have '.($total === 1 ? '1 listing' : "{$total} listings")."{$name}.", 90,
            points: $status !== null || $total === 0 ? [] : [implode(', ', array_map(fn (string $key, mixed $many): string => ((int) $many).' '.mb_strtolower(Status::from($key)->label()), array_map(strval(...), array_keys($counts->all())), $counts->all()))],
            items: array_values($some->map(fn (Listing $one): array => ['title' => $one->address(), 'detail' => "{$one->status->label()}. {$one->priceLabel()}", 'action' => 'Open', 'href' => "/listings/{$one->id}"])->all()),
            steps: [['kind' => 'link', 'label' => 'Open my listings', 'href' => '/listings'.($status === null ? '' : "?show={$status->value}")]]);
    }

    public function plan(string $skill, array $said, Asker $asker): array
    {
        throw new NotClear('Please change a home on its own page.');
    }

    public function do(string $skill, array $exact, Asker $asker): Done
    {
        throw new NotClear('Please change a home on its own page.');
    }

    private function may(Asker $asker): bool
    {
        return $asker->user !== null && in_array($asker->role?->role, [Role::Agent, Role::Agency, Role::Staff, Role::PropertyManager], true) && $asker->role->can(Permission::Listings);
    }
}
