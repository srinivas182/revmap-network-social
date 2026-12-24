<?php

declare(strict_types=1);

namespace App\Modules\Site;

use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** The words on the site: Admin's newest version, or the ones that come with the platform. */
final class Pages
{
    public function __construct(private readonly Settings $settings) {}

    /** @return array{title: string, body: string, changedAt: string|null} */
    public function get(SitePage $page): array
    {
        $saved = DB::table('site_pages')->where('slug', $page->value)->orderByDesc('id')->first();

        return $saved === null ? ['title' => $page->title(), 'body' => $this->original($page), 'changedAt' => null] : ['title' => $saved->title, 'body' => $saved->body, 'changedAt' => CarbonImmutable::parse($saved->created_at)->toIso8601String()];
    }

    public function original(SitePage $page): string
    {
        return trim((string) file_get_contents(__DIR__."/words/{$page->value}.md"));
    }

    /** Safe to show: any HTML that someone typed is taken out, and links can only be links. */
    public function html(string $body): string
    {
        return Str::markdown($this->fill($body), ['html_input' => 'strip', 'allow_unsafe_links' => false]);
    }

    private function fill(string $body): string
    {
        $email = $this->settings->get('messages.support-email') ?? $this->settings->get('messages.sender-email');

        return strtr($body, ['{company}' => (string) $this->settings->get('messages.address'), '{name}' => (string) $this->settings->get('messages.company'), '{email}' => "[{$email}](mailto:{$email})", '{website}' => (string) parse_url(url('/'), PHP_URL_HOST)]);
    }
}
