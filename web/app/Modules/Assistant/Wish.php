<?php

declare(strict_types=1);

namespace App\Modules\Assistant;

use Illuminate\Support\Str;

/** What someone is after, from plain words. No AI, so it is the same every time. */
final class Wish
{
    /** What a call can be about => the words on the board of the agent */
    public const ABOUT = ['home' => 'A home', 'sell' => 'Selling a home', 'manage' => 'Renting out a home', 'buy' => 'Buying a home', 'join' => 'Joining Social Real Estate', 'other' => 'A question'];

    /** What we say when someone wants it done, and does not ask how. */
    private const YES = [
        'home' => 'Yes. Choose a time, and the agent of this home calls you.', 'sell' => 'An agent can look at your home and tell you what to expect. Start with a short call.', 'manage' => 'An agent can find a tenant and look after your rental. Start with a short call.',
        'buy' => 'An agent can help you look. Start with a short call.', 'join' => 'Good. Someone at SRE can help you start.', 'other' => 'Yes. Choose a time, and a person calls you.',
    ];

    public static function yes(string $wish): string
    {
        return self::YES[$wish] ?? self::YES['other'];
    }

    /** "I want to sell my home" is a wish. "How do I get my home ready to sell?" is a question. */
    public static function isRequest(string $question): bool
    {
        $text = Str::lower($question);

        return preg_match('/\b(call|ring|phone) (me|back)\b|\b(talk|speak) (to|with)\b/u', $text) === 1 || preg_match('/\b(how|what|why|when|where|which|who|does|do i|is|are|cost|costs|fee|fees|should)\b/u', $text) === 0;
    }

    /** @return key-of<self::ABOUT>|null */
    public static function of(string $question, bool $onHome): ?string
    {
        $text = ' '.Str::lower($question).' ';
        $has = fn (string $pattern): bool => preg_match("/\b({$pattern})\b/u", $text) === 1;

        return match (true) {
            $has('(join|sign up|signing up|register|become a member|open an account|work with (you|sre)|partner with|list with (you|sre))') && ! $has('waiting list|newsletter') => 'join',
            $has('rent out|(manage|let|lease) (my|our|a) (rental|investment|property|home|house|unit|apartment)|property manager') => 'manage',
            $has('(sell|selling|list|listing) (my|our|a|the) (own )?(home|house|unit|apartment|flat|property|place|land|farm|townhouse)|(thinking of|ready to|want to|how to) sell(ing)?|apprais\w*|valuation|(worth|value) of (my|our)|(my|our) (home|house|unit|apartment|property|place)( \w+)? worth') => 'sell',
            $has('call me|ring me|phone me|call back|(talk|speak) (to|with) (someone|somebody|a person|a human|an agent|the agent|him|her|them)|real person|human being') => $onHome ? 'home' : 'other',
            $has('buyers?.? agent|help me (buy|find)|first home buyer|buying (a|my|our) (first )?(home|house|unit|apartment|place)') => 'buy',
            default => null,
        };
    }
}
