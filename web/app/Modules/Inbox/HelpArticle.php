<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $slug
 * @property string $topic
 * @property string $title
 * @property string $body
 * @property bool $is_public
 * @property int $yes
 * @property int $no
 * @property CarbonImmutable $updated_at
 */
final class HelpArticle extends Model
{
    protected $guarded = [];

    protected $hidden = ['words'];

    protected function casts(): array
    {
        return ['is_public' => 'boolean', 'updated_at' => 'immutable_datetime'];
    }

    /** Safe to show: HTML that someone typed is taken out, and links can only be links. */
    public static function html(string $body): string
    {
        return Str::markdown($body, ['html_input' => 'strip', 'allow_unsafe_links' => false]);
    }

    /** The words alone, on one line. */
    public static function plain(string $body): string
    {
        return trim((string) preg_replace(['/\s+/', '/ (?=[.,;:!?])/'], [' ', ''], html_entity_decode(strip_tags(str_replace('<', ' <', self::html($body))), ENT_QUOTES)));
    }

    /** @return Collection<int, self> the best first; any of the words may fit, so a whole sentence finds something */
    public static function matching(string $words, int $most): Collection
    {
        preg_match_all('/[\pL\pN]{3,}/u', Str::lower($words), $found);
        $any = implode(' or ', array_slice(array_unique($found[0]), 0, 20));

        return $any === '' ? new Collection : self::query()->where('is_public', true)->whereRaw("words @@ websearch_to_tsquery('english', ?)", [$any])->orderByRaw("ts_rank(words, websearch_to_tsquery('english', ?)) desc", [$any])->limit($most)->get();
    }
}
