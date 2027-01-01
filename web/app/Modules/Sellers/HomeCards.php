<?php

declare(strict_types=1);

namespace App\Modules\Sellers;

use App\Models\User;
use App\Modules\Billing\Contracts\PrepaidPackages;
use App\Modules\Listings\Contracts\OwnerHomes;
use App\Modules\Sellers\Contracts\OwnerCards;
use App\Platform\Events\EventRecorder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final class HomeCards implements OwnerCards
{
    private const FACTS = [...Card::HOME, 'hope', 'sell_when'];

    public function __construct(private readonly EventRecorder $events, private readonly PrepaidPackages $shelf, private readonly OwnerHomes $homes) {}

    public function of(User $user): array
    {
        return array_values(Card::query()->with('proofs')->where('user_id', $user->id)->orderByDesc('id')->limit(100)->get()->map(self::view(...))->all());
    }

    public function find(User $user, int $id): ?array
    {
        $card = Card::query()->with('proofs')->where('user_id', $user->id)->find($id);

        return $card === null ? null : self::view($card);
    }

    public function add(User $user, array $facts, bool $isForOther = false): int
    {
        abort_if(Card::query()->where('user_id', $user->id)->where('is_for_other', $isForOther)->count() >= 50, 422, $isForOther ? '50 owners have not answered yet. Ask them first.' : 'You have 50 cards. Take one away first.');

        return Card::query()->create([...Arr::only($facts, self::FACTS), 'user_id' => $user->id, 'is_for_other' => $isForOther])->id;
    }

    public function change(User $user, int $id, array $facts): void
    {
        $card = Card::query()->with('proofs')->where('user_id', $user->id)->findOrFail($id);
        $card->update(Arr::only($facts, self::isFixed($card) ? array_diff(self::FACTS, Card::ADDRESS) : self::FACTS));
    }

    public function remove(User $user, int $id): void
    {
        $card = Card::query()->withCount(['proofs', 'asks'])->where('user_id', $user->id)->findOrFail($id);
        abort_if($card->listing_id !== null || $card->proofs_count > 0 || $card->asks_count > 0 || $this->shelf->of($user->id, $this->homes->place($card->only(Card::ADDRESS))) !== null, 409, 'This home is part of a sale. Take it away under My home for sale.');
        DB::transaction(function () use ($card, $user): void {
            $this->events->record(new CardDropped($user->id, $card->id));
            $card->delete();
        });
    }

    public function hand(User $from, int $id, User $to): void
    {
        Card::query()->where(['user_id' => $from->id, 'is_for_other' => true])->findOrFail($id)->update(['user_id' => $to->id, 'is_for_other' => false]);
    }

    private static function isFixed(Card $card): bool
    {
        return in_array($card->proofs->first()?->status, ['waiting', 'ok'], true);
    }

    /** @return array{id: int, address: string, facts: array<string, mixed>, listing: int|null, isFixed: bool, isForOther: bool} */
    private static function view(Card $card): array
    {
        return ['id' => $card->id, 'address' => $card->address(), 'facts' => $card->only(self::FACTS), 'listing' => $card->listing_id, 'isFixed' => self::isFixed($card), 'isForOther' => $card->is_for_other];
    }
}
