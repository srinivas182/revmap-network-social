<?php

declare(strict_types=1);

namespace App\Modules\Access;

use App\Modules\Access\Contracts\MobileProof;
use App\Modules\Messages\Contracts\Messenger;

final readonly class TextProof implements MobileProof
{
    public function __construct(private Codes $codes, private Messenger $messenger) {}

    public function canAsk(): bool
    {
        return $this->messenger->canText() || TestCode::isOn();
    }

    public function tidy(string $phone): ?string
    {
        return Phone::tidy($phone);
    }

    public function send(string $purpose, string $phone, string $words, ?string $ip): void
    {
        $this->codes->limit($phone, $ip);
        $code = $this->codes->make($purpose, $phone);
        $this->messenger->canText() && $this->messenger->text($phone, "{$code} is the code. {$words}");
    }

    public function check(string $purpose, string $phone, string $code): bool
    {
        $code = (string) preg_replace('/\D/', '', $code);

        // A test server has no text service, so testers type the test code.
        return $this->codes->check($purpose, $phone, $code) || (TestCode::isOn() && $code === TestCode::CODE);
    }
}
