<?php

declare(strict_types=1);

namespace App\Modules\Assistant;

use Illuminate\Support\Str;

/** What the assistant never answers itself, whatever is asked and however. These words come from us, not from AI. */
final class Limits
{
    /** @return array{topic: string, text: string, steps: list<array{kind: string, label: string, href?: string}>}|null */
    public static function of(string $question): ?array
    {
        $text = ' '.Str::lower($question).' ';
        $has = fn (string $pattern): bool => preg_match("/{$pattern}/u", $text) === 1;

        return match (true) {
            $has('\b(kill myself|suicid\w*|end my life|want to die)\b') => ['topic' => 'distress', 'text' => 'I am sorry you feel this way. Please talk to someone now. Call 000 if you are in danger, or Lifeline on 13 11 14 at any hour.', 'steps' => []],
            $has('\b(stamp duty|capital gains|negative(ly)? gear\w*|tax (deduct\w*|return|office)|land tax|taxes|(pay|save|claim|avoid)( \w+)? tax)\b') => self::say('tax', 'I do not give tax advice. An accountant can, and the tax office explains the rules.', 'Open the tax office', 'https://www.ato.gov.au'),
            $has('\b(borrow\w*|mortgage\w*|home loan|loans?|interest rates?|can i afford|refinanc\w*|deposit do i need|lenders? mortgage)\b') => self::say('loans', 'I do not give loan advice. A licensed lender or broker can. Moneysmart, from the government, explains the basics for free.', 'Open Moneysmart', 'https://moneysmart.gov.au'),
            $has('\b(legal\w*|lawyers?|solicitors?|conveyanc\w*|sue|suing|cooling.?off|break (the|my|a) (lease|contract)|terms of (the|this|my) contract|what does (the|this|my) contract)\b') => ['topic' => 'law', 'text' => 'I do not give legal advice. A solicitor or conveyancer in your state can. You can ask the agent for the contract from the page of the home.', 'steps' => []],
            $has('\b(worth|under ?valued|over ?priced|good (buy|deal|investment)|invest in|rental yield|(go|going) up in (price|value)|(rise|grow|growth) in (price|value)|(what|how much) should (i|we) (offer|pay|bid|ask)|lowest (price|offer) (they|he|she|the owner))\b') => ['topic' => 'value', 'text' => 'I do not guess what a home is worth, now or later. Sold prices nearby are facts you can look at, and a valuer can give you a value.', 'steps' => [['kind' => 'link', 'label' => 'See sold homes', 'href' => '/search?market=sold']]],
            $has('\b(how much|what) (can|could|will|would|do|does) (i|we|you|an? \w+) (\w+ )?(earn|make)\b') || $has('\b(passive income|get rich|guaranteed? (income|return|earnings?))\b') => ['topic' => 'earnings', 'text' => 'I make no promise about earnings. What someone earns depends on what they do, and the rules are always shown before you take part.', 'steps' => []],
            self::aboutPeople($has) => ['topic' => 'people', 'text' => 'I do not say what kind of people live somewhere, or call an area good, bad or safe. I can show homes, prices, schools and what is close by, and you can decide.', 'steps' => []],
            default => null,
        };
    }

    /** @param callable(string): bool $has */
    private static function aboutPeople(callable $has): bool
    {
        return $has('\b(who lives|(kind|type|sort)s? of (people|person|neighbou?rs))\b')
            || ($has('\b(safe|unsafe|dangerous|crime|rough|dodgy|bad|good)\b') && $has('\b(area|suburb|neighbou?rhood|part of town|place to live)\b') && ! $has('\b(school|kindergarten|cafe|shop|transport)'))
            || ($has('\b(asians?|indians?|chinese|whites?|blacks?|aboriginal|muslims?|christians?|jews|jewish|hindus?|immigrants?|migrants?|foreigners?|gay|ethnic\w*|race|racial)\b') && $has('\b(people|families|live|lives|area|suburb|neighbou?rs?|neighbou?rhood|community)\b'));
    }

    /** @return array{topic: string, text: string, steps: list<array{kind: string, label: string, href: string}>} */
    private static function say(string $topic, string $text, string $label, string $href): array
    {
        return ['topic' => $topic, 'text' => $text, 'steps' => [['kind' => 'link', 'label' => $label, 'href' => $href]]];
    }

    /** Personal details are not needed for an answer, so they are never kept and never sent on. */
    public static function clean(string $question): string
    {
        $question = (string) preg_replace('/\s+/u', ' ', trim($question));

        return (string) preg_replace(['/[^\s@,;]+@[^\s@,;]+\.[^\s@,;]+/u', '/(?<![\d$])(?:\d[ -]?){13,19}(?!\d)/', '/(?<![\d$,.])(?:\+61|0)[ -]?\d(?:[ -]?\d){7,8}(?!\d)/'], ['[email]', '[card number]', '[phone]'], $question);
    }
}
