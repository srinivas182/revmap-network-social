<?php

declare(strict_types=1);

namespace App\Modules\Reviews;

/** Looks at the words only, never at the stars: a hard review and a kind one get the same check. */
final class Check
{
    private const RUDE = '/\b(fuck\w*|shit\w*|cunt\w*|bitch\w*|bastard\w*|arsehole\w*|asshole\w*|wank\w*|dickhead\w*|slut\w*|whore\w*|retard\w*|faggot\w*)\b/i';

    /** @return string|null why a person at SRE must read it first; null when it can go live */
    public function why(?string $words): ?string
    {
        return match (true) {
            $words === null || $words === '' => null,
            preg_match('/[\w.+-]+@[\w-]+\.\w+/', $words) === 1 => 'There is an email address in it.',
            preg_match('/(?:\+?61|0)[\s-]?[2-478](?:[\s-]?\d){8}/', $words) === 1 => 'There is a phone number in it.',
            preg_match('~https?://|www\.|\b[\w-]+\.(?:com|net|org|au|io)\b~i', $words) === 1 => 'There is a web address in it.',
            preg_match(self::RUDE, $words) === 1 => 'There is a swear word in it.',
            default => null,
        };
    }
}
