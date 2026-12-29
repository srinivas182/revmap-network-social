<?php

declare(strict_types=1);

namespace App\Modules\Offers;

use App\Models\User;
use App\Modules\Access\Contracts\MobileProof;
use App\Platform\Settings\Settings;
use Illuminate\Validation\ValidationException;

/** A code to the mobile of whoever chooses a buyer, so nobody does it by mistake or on a computer that was left open. */
final readonly class ChoiceCode
{
    public function __construct(private MobileProof $proof, private Settings $settings) {}

    public function isAsked(): bool
    {
        return $this->settings->get('offers.code') === true && $this->proof->canAsk();
    }

    /** @return string the end of the number, so people know which phone to look at */
    public function send(User $user, Offer $offer, ?string $ip): string
    {
        $phone = $this->phone($user);
        $this->proof->send($this->purpose($offer), $phone, "It chooses buyer {$offer->number} for a home on Social Real Estate.", $ip);

        return substr($phone, -3);
    }

    public function check(User $user, Offer $offer, ?string $code): void
    {
        if ($this->isAsked() && (blank($code) || ! $this->proof->check($this->purpose($offer), $this->phone($user), (string) $code))) {
            throw ValidationException::withMessages(['code' => 'This is not the right code, or it is too old. Send a new one.']);
        }
    }

    private function phone(User $user): string
    {
        return $this->proof->tidy((string) $user->phone) ?? throw ValidationException::withMessages(['code' => 'Add your mobile first. We send the code there.']);
    }

    private function purpose(Offer $offer): string
    {
        return "offer.{$offer->id}";
    }
}
