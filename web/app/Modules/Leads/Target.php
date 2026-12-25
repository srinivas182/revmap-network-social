<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Modules\Adverts\Contracts\AdvertSpots;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Modules\People\Contracts\PublicPeople;
use App\Modules\Sellers\Contracts\HomeOwners;

/** Who a question goes to. There is always exactly one board. */
final readonly class Target
{
    /** @param string $to the name that the person sees and agrees to */
    public function __construct(public string $kind, public int $subject, public string $about, public string $to, public string $board, public ?int $agent, public ?int $tell, public bool $isCall = false) {}

    public static function find(string $kind, int $id): ?self
    {
        return match ($kind) {
            'home' => self::home($id), 'agent' => self::agent($id), 'advert' => self::advert($id), default => null,
        };
    }

    public function agency(): ?int
    {
        return str_starts_with($this->board, 'a:') ? (int) substr($this->board, 2) : null;
    }

    public function forCall(?string $about): self
    {
        return new self($this->kind, $this->subject, $about ?? $this->about, $this->to, $this->board, $this->agent, $this->tell, true);
    }

    /** The exact words beside the box. They are kept with each lead. */
    public function agreement(): string
    {
        return ($this->isCall ? "Send my details to {$this->to}, so they can call me." : "Send my details to {$this->to}, so they can answer me.").' Social Real Estate gives them to nobody else.'.($this->isRead() ? ' The owner of the home can read the chat, without your phone number and email.' : '');
    }

    /** The seller may read along. Whoever writes knows it before they start. */
    private function isRead(): bool
    {
        return $this->kind === 'home' && ! $this->isCall && app(HomeOwners::class)->readers($this->subject) !== [];
    }

    private static function home(int $id): ?self
    {
        $home = app(PublicHomes::class)->find($id);

        if ($home?->ownerId !== null) {
            return new self('home', $id, (string) $home->card['address'], 'the owner of this home', Board::ofPerson($home->ownerId, 'home'), $home->ownerId, $home->ownerId);
        }

        return $home === null || ($home->agencyId === null && $home->agentId === null) ? null
            : self::to('home', $id, (string) $home->card['address'], $home->agentId, $home->agencyId);
    }

    private static function agent(int $id): ?self
    {
        $agent = app(PublicPeople::class)->agents([$id])[$id] ?? null;

        return $agent === null ? null : self::to('agent', $id, "Question for {$agent['name']}", $id, $agent['agencyId']);
    }

    private static function to(string $kind, int $id, string $about, ?int $agent, ?int $agency): self
    {
        $people = app(PublicPeople::class);
        $names = array_filter([$agent === null ? null : ($people->agents([$agent])[$agent]['name'] ?? null), $agency === null ? null : ($people->agencies([$agency])[$agency]['name'] ?? null)]);

        return new self($kind, $id, $about, implode(' at ', $names), $agency === null ? Board::ofPerson((int) $agent, 'home') : Board::ofAgency($agency), $agent, $agent ?? ($agency === null ? null : app(AgencyDirectory::class)->owner($agency)));
    }

    private static function advert(int $id): ?self
    {
        $advert = app(AdvertSpots::class)->forQuote($id);

        return $advert === null ? null : new self('advert', $id, "{$advert['title']} ({$advert['postcode']})", $advert['business'], Board::ofPerson($advert['userId'], 'advert'), $advert['userId'], $advert['userId']);
    }
}
