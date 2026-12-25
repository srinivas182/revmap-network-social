<?php

declare(strict_types=1);

namespace App\Modules\Launch;

use App\Models\User;
use App\Modules\Launch\Contracts\OldPages;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\People\Contracts\PublicPeople;
use App\Platform\Features\Features;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

/** Links of the old website still work: in Google, in old emails and on printed signs. */
final readonly class OldLinks implements OldPages
{
    /** Pages that only have another address now. The rest of the path stays off. */
    private const PAGES = [
        'about-us' => '/about', 'faq' => '/faqs', 'contact-us' => '/contact', 'trust-centre' => '/privacy-policy', 'pricing-plan' => '/prices', 'agencies' => '/agents', 'compare-agents' => '/agents', 'compare-agencies' => '/agents', 'agent-details' => '/agents',
        'advertise' => '/join', 'see-it-first' => '/early', 'preregister' => '/join', 'thankyou' => '/', 'register' => '/join', 'properties' => '/search', 'home' => '/search', 'search-results' => '/search', 'property' => '/search', 'agency' => '/agents', 'agent' => '/agents', 'agency-details' => '/agents', 'book-inspection' => '/search', 'blogs' => '/', 'blog' => '/', 'user' => '/dashboard', 'forget-password' => '/login', 'compare-properties' => '/search', 'early-access' => '/early',
    ];

    private const SEARCHES = ['buy' => 'buy', 'rent' => 'rent', 'sold' => 'sold', 'leased' => 'let'];

    public function __construct(private PublicHomes $homes, private PublicPeople $people, private Features $features) {}

    public function add(string $path, string $kind, ?int $target, ?string $place = null): void
    {
        DB::table('old_links')->insertOrIgnore(['path' => Str::limit(Str::lower($path), 300, ''), 'kind' => $kind, 'target_id' => $target, 'place' => $place]);
    }

    public function known(string $path): ?string
    {
        $row = $this->features->enabled('launch.old-links') ? DB::table('old_links')->where('path', Str::lower($path))->first() : null;

        return $row === null ? null : $this->use($row);
    }

    /** Where an old address leads now, or null when it is just a wrong address. */
    public function find(string $path): ?string
    {
        $parts = explode('/', trim(Str::lower(rawurldecode($path)), '/'));
        $first = $parts[0];

        if (isset($parts[1])) {
            // The old site put a code after the address of a home. Only the first two parts say which one it is.
            $row = DB::table('old_links')->where('path', "/{$first}/{$parts[1]}")->first();

            if ($row !== null) {
                return $this->use($row);
            }
        }

        if (isset(self::SEARCHES[$first])) {
            return self::search(self::SEARCHES[$first], Str::slug($parts[1] ?? ''));
        }

        return self::PAGES[$first] ?? null;
    }

    private function use(stdClass $row): string
    {
        DB::table('old_links')->where('id', $row->id)->update(['uses' => DB::raw('uses + 1'), 'used_at' => now()]);

        return $this->target($row);
    }

    /** "Geelong, VIC 3220" is a place that we know by "geelong-vic-3220". Anything else opens the whole search. */
    private static function search(string $market, string $place): string
    {
        return '/search?'.http_build_query(array_filter(['market' => $market, 'places' => preg_match('/-(vic|nsw|qld|wa|sa|tas|act|nt)-\d{4}$/', $place) === 1 ? [$place] : null]));
    }

    private function target(stdClass $row): string
    {
        $id = (int) $row->target_id;

        return match ($row->kind) {
            'home' => ($page = $id === 0 ? null : $this->homes->page($id)) === null ? self::search('buy', Str::slug((string) $row->place)) : "/property/{$page['slug']}",
            'agent' => ($one = $this->people->agents([$id])[$id] ?? null) === null ? '/agents' : "/agent/{$one['slug']}",
            'agency' => ($one = $this->people->agencies([$id])[$id] ?? null) === null ? '/agents' : "/agency/{$one['slug']}",
            default => ($code = User::query()->whereKey($id)->value('share_code')) === null ? '/join' : "/r/{$code}",
        };
    }
}
