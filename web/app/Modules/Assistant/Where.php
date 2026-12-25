<?php

declare(strict_types=1);

namespace App\Modules\Assistant;

use App\Models\User;
use App\Modules\Leads\Contracts\CallLeads;
use App\Modules\People\Contracts\PublicPeople;
use App\Modules\Sharing\Contracts\ShareTrail;
use Illuminate\Http\Request;

/** Where someone is while they ask, and who gets a lead from there. There is always one person, or none yet. */
final readonly class Where
{
    /** After this many days, joining through a link no longer counts as coming from it. */
    private const DAYS = 90;

    /**
     * @param  string  $source  home, agent, link or site
     * @param  int|null  $agent  whose home or page this is
     * @param  int|null  $linkUser  whose personal link brought them
     * @param  bool  $linkCalls  that person is an agent who can take a call
     */
    public function __construct(public string $source, public ?int $home, public ?int $agent, public ?int $page, public ?int $link, public ?int $linkUser, public bool $linkCalls) {}

    public static function find(Request $request, ?User $user, ?int $home, ?int $page): self
    {
        $leads = app(CallLeads::class);
        $people = app(PublicPeople::class);
        $onHome = $home === null ? null : $leads->to('home', $home);
        $onPage = $onHome !== null || $page === null || ! isset($people->agents([$page])[$page]) ? null : $page;
        $trail = app(ShareTrail::class)->of($request);
        // In the app there is no link to remember. Someone who joined through a link still came through it.
        $by = $trail['user'] ?? ($user?->introduced_by !== null && $user->created_at->gt(now()->subDays(self::DAYS)) ? (int) $user->introduced_by : null);
        $source = $onHome !== null ? 'home' : ($onPage !== null ? 'agent' : ($by !== null ? 'link' : 'site'));

        return new self($source, $onHome === null ? null : $home, $onHome['agent'] ?? $onPage, $onPage, $trail['link'] ?? null, $by, $by !== null && isset($people->agents([$by])[$by]));
    }

    /**
     * A question about a home is for the agent of that home. Everything else goes to the agent whose page it is,
     * then to the person whose link they followed. When there is neither, the visitor chooses.
     *
     * @return array{kind: string, id: int}|null
     */
    public function to(string $about, ?User $user): ?array
    {
        $found = match (true) {
            $about === 'join' => ['kind' => 'sre', 'id' => 0],
            $this->home !== null && $about === 'home' => ['kind' => 'home', 'id' => $this->home],
            $this->page !== null => ['kind' => 'agent', 'id' => $this->page],
            $this->linkCalls => ['kind' => 'agent', 'id' => (int) $this->linkUser],
            default => null,
        };

        // Nobody books a call with themselves.
        return $found !== null && $user !== null && $found['kind'] === 'agent' && $found['id'] === $user->id ? null : $found;
    }
}
