<?php

declare(strict_types=1);

namespace App\Modules\Reviews;

/** Looks at the words only, never at the stars: a hard review and a kind one get the same check. */
final class Check
{
    private const EMAIL = '/[\w.+-]+@[\w-]+\.\w+/';

    private const PHONE = '/(?:\+?61|0)[\s-]?[2-478](?:[\s-]?\d){8}/';

    private const WEB = '~https?://|www\.|\b[\w-]+\.(?:com|net|org|au|io)\b~i';

    private const RUDE = '/\b(fuck\w*|shit\w*|cunt\w*|bitch\w*|bastard\w*|arsehole\w*|asshole\w*|wank\w*|dickhead\w*|slut\w*|whore\w*|retard\w*|faggot\w*)\b/i';

    /** @return string|null what the writer takes out before it can be sent: contact details are never part of a review */
    public function details(?string $words): ?string
    {
        return match (true) {
            $words === null || $words === '' => null,
            preg_match(self::EMAIL, $words) === 1 => 'Take the email address out. Everyone can read this.',
            preg_match(self::PHONE, $words) === 1 => 'Take the phone number out. Everyone can read this.',
            preg_match(self::WEB, $words) === 1 => 'Take the web address out. Everyone can read this.',
            default => null,
        };
    }

    /** @return string|null why a person at SRE must read it first; null when it can go live */
    public function why(?string $words): ?string
    {
        return match (true) {
            $words === null || $words === '' => null,
            preg_match(self::EMAIL, $words) === 1 => 'There is an email address in it.',
            preg_match(self::PHONE, $words) === 1 => 'There is a phone number in it.',
            preg_match(self::WEB, $words) === 1 => 'There is a web address in it.',
            preg_match(self::RUDE, $words) === 1 => 'There is a swear word in it.',
            default => null,
        };
    }
}
