<?php

declare(strict_types=1);

namespace App\Modules\Adverts;

use App\Platform\Net\OutsideFile;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Str;

/** Reads the front page of the website of a business, to start its advert. Only words for people are kept, never code or email addresses. */
final readonly class Site
{
    private const MOST = 1_500_000;

    /** Words on the page that tell the kind of business. The first kind with the most hits wins. */
    private const KINDS = [
        'Home loans' => 'mortgage|home loan|lending', 'Building inspections' => 'building inspection|pest inspection|pre-purchase', 'Conveyancing' => 'conveyanc|settlement', 'Moving' => 'removal|moving|movers', 'Plumbing' => 'plumb|hot water|drain', 'Electrical' => 'electric|switchboard|lighting', 'Cleaning' => 'cleaning|cleaner', 'Painting' => 'painting|painter',
        'Gardening' => 'garden|lawn|mowing|landscap', 'Building and renovation' => 'renovat|builder|extension|carpent', 'Flooring' => 'floor|carpet|tiles', 'Furniture' => 'furniture|sofa|mattress', 'Solar' => 'solar', 'Security' => 'alarm|security camera|locksmith', 'Insurance' => 'insurance', 'Pest control' => 'termite|pest control', 'Pools' => 'pool', 'Storage' => 'storage',
        'Local shop or cafe' => 'cafe|coffee|bakery|restaurant', 'Health and fitness' => 'gym|physio|fitness|yoga', 'Childcare' => 'childcare|kindergarten|early learning',
    ];

    public function __construct(private OutsideFile $files) {}

    /** @return array{business: string, title: string, words: string, phone: string|null, category: string|null, text: string}|null null when there is nothing to read */
    public function read(string $url): ?array
    {
        $html = $this->files->fetch($url, self::MOST);

        if (! str_contains(Str::lower(substr($html, 0, 5000)), '<html')) {
            return null;
        }

        $page = new DOMDocument;
        @$page->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $path = new DOMXPath($page);
        $meta = fn (string $name): string => self::clean((string) $path->evaluate("string(//meta[@name='{$name}' or @property='{$name}']/@content)"));

        foreach (iterator_to_array($path->query('//script|//style|//noscript|//svg|//form|//template') ?: []) as $gone) {
            $gone instanceof DOMElement && $gone->remove();
        }

        $name = $meta('og:site_name');
        $title = self::clean((string) $path->evaluate('string(//title)'));
        $parts = preg_split('/\s+[|–—-]\s+/u', $title) ?: [];
        $first = self::clean((string) $path->evaluate('string(//h1)'));
        $about = $meta('description') ?: $meta('og:description');
        $text = self::clean(implode('. ', array_map(fn (object $one): string => $one instanceof DOMElement ? $one->textContent : '', iterator_to_array($path->query('//h1|//h2|//h3|//p|//li') ?: []))));

        if ($text === '' && $about === '') {
            return null;
        }

        preg_match('/(?:\+61|\(0\d\)|\b0\d|\b1[38]00)[\d ]{6,12}\d/', self::clean((string) $path->evaluate('string(//body)')), $phone);
        $all = Str::lower("{$title} {$about} {$text}");
        $hits = array_map(fn (string $words): int => (int) preg_match_all("/\\b(?:{$words})/", $all), self::KINDS);
        arsort($hits);

        return [
            'business' => Str::limit($name ?: (string) (array_last($parts) ?: $title), 80, ''), 'title' => self::cut($first ?: (string) ($parts[0] ?? ''), 80), 'words' => self::cut($about ?: $text, 160),
            'phone' => isset($phone[0]) ? trim($phone[0]) : null, 'category' => reset($hits) > 0 ? (string) array_key_first($hits) : null, 'text' => Str::limit($text, 2500, ''),
        ];
    }

    private static function clean(string $words): string
    {
        $words = (string) preg_replace('/[^\s@]+@[^\s@]+\.\w+/u', '', $words);

        return trim((string) preg_replace('/\s+/u', ' ', mb_scrub($words)));
    }

    /** Ends at a whole word. */
    private static function cut(string $words, int $most): string
    {
        return mb_strlen($words) <= $most ? $words : rtrim((string) preg_replace('/\s+\S*$/u', '', mb_substr($words, 0, $most)), ' ,;:-');
    }
}
