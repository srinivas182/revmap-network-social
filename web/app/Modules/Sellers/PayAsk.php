<?php

declare(strict_types=1);

namespace App\Modules\Sellers;

use App\Models\User;
use App\Modules\Listings\Contracts\OwnerHomes;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Modules\Sellers\Contracts\SellerPays;
use App\Platform\Audit\Audit;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** "Seller Paid", chosen by an agent. */
final readonly class PayAsk implements SellerPays
{
    public function __construct(private Desk $desk, private OwnerHomes $homes, private Messenger $messenger, private Audit $audit) {}

    public function sellers(array $listingIds): array
    {
        $homes = $this->homes->of($listingIds);

        return Seller::query()->with('user:id,name,email')->whereIn('listing_id', $listingIds)->whereIn('status', ['active', 'invited'])->orderByRaw("status = 'active' desc, id")->get()->unique('listing_id')
            ->mapWithKeys(fn (Seller $one): array => [$one->listing_id => ['name' => $one->user?->name, 'email' => (string) ($one->user->email ?? $one->email), 'asked' => $one->is_to_pay || ($homes[$one->listing_id]->payBy ?? null) !== null]])->all();
    }

    public function ask(User $agent, int $listingId, string $address, ?string $email): string
    {
        $seller = Seller::query()->with('user:id,name')->where(['listing_id' => $listingId, 'status' => 'active'])->whereNotNull('user_id')->orderBy('id')->first();

        if ($seller !== null) {
            $this->now($agent->name, $listingId, $address, (int) $seller->user_id);

            return (string) $seller->user?->name;
        }

        $waiting = Seller::query()->where(['listing_id' => $listingId, 'status' => 'invited'])->orderBy('id')->first();
        $email = Str::lower(trim((string) ($email ?? $waiting?->email)));

        if ($email === '') {
            throw ValidationException::withMessages(["seller.{$listingId}" => 'Type the email of the seller.']);
        }

        $this->invite($agent, $listingId, $address, $email, true);

        return $email;
    }

    /** The seller has an account: a message, and the choice of the package waits in My home. */
    public function now(string $agent, int $listingId, string $address, int $sellerId): void
    {
        $this->homes->askToPay($listingId, $sellerId);
        $this->desk->tell($sellerId, "seller-pay.{$listingId}.".now()->getTimestamp(), 'Your home is ready to go live', $address, "/publish?homes={$listingId}", ["{$agent} has {$address} ready.", 'Choose a package and pay for it, and the home goes live at once. You see the whole price first.', 'It is your package. You can take it to another agent, and list this home again, at no new cost.'], 'Choose a package');
    }

    public function invite(User $agent, int $listingId, string $address, string $email, bool $isToPay = false): void
    {
        /** @var Collection<int, Seller> $here */
        $here = Seller::query()->with('user:id,email')->where('listing_id', $listingId)->whereIn('status', ['invited', 'active'])->get();
        $wrong = match (true) {
            $email === Str::lower($agent->email) => 'This is you.', $here->contains(fn (Seller $one): bool => $one->status === 'active' && $one->user?->email === $email) => 'They follow this home already.', $here->where('email', '<>', $email)->count() >= 6 => 'A home can have 6 sellers.', default => null,
        };
        $wrong === null || throw ValidationException::withMessages($isToPay ? ["seller.{$listingId}" => $wrong] : ['email' => $wrong]);
        $token = Str::random(40);
        $one = $here->first(fn (Seller $some): bool => $some->status === 'invited' && $some->email === $email) ?? new Seller(['listing_id' => $listingId, 'email' => $email, 'status' => 'invited']);
        $one->forceFill(['token' => $token, 'invited_by' => $agent->id, 'is_to_pay' => $isToPay || $one->is_to_pay, 'created_at' => now()])->save();
        $lines = $isToPay ? ["{$agent->name} has {$address} ready for Social Real Estate, and says that you pay for the package.", 'Join first. It is free. Then you choose the package and see the whole price before you pay.', 'It is your package. You can take it to another agent, and list this home again, at no new cost.']
            : ["{$agent->name} sells {$address} and invites you to follow it on Social Real Estate.", 'You see how many people look, ask and visit, and you get a short report each Monday. It is free.'];
        $this->messenger->email($email, new Letter($isToPay ? "Choose the package for {$address}" : "Follow the sale of {$address}", $isToPay ? 'Your home is ready to go live' : 'Follow your home, live', 'there', $lines, button: $isToPay ? 'Join and choose' : 'See my home', link: url("/sell/join/{$token}"), note: "Do you not know {$agent->name}? Then do nothing. The invitation ends after 30 days.", key: 'sellers.invite'));
        // Someone with an account sees it under the bell too, in every role. An email can get lost.
        $known = User::query()->where('email', $email)->whereNotNull('email_verified_at')->value('id');
        $known === null || $this->desk->tell((int) $known, "seller-invite.{$token}", "{$agent->name} invites you to follow your home", $address, "/sell/join/{$token}");
        $this->audit->record('seller.invited', "listing:{$listingId}");
    }
}
