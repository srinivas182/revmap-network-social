<?php

declare(strict_types=1);

namespace App\Modules\Messages;

use App\Modules\Messages\Contracts\Letter;
use Illuminate\Contracts\Validation\Validator as Check;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\HtmlString;

/** The parts an email is built from. Whatever someone types is shown as words, never as code. */
final class Blocks
{
    public const TYPES = ['heading', 'text', 'list', 'box', 'picture', 'button', 'line', 'details'];

    /** What may stand in the words, and is filled in for each person. */
    public const MARKS = ['first' => 'First name', 'title' => 'What it is about', 'subject' => 'The usual subject', 'company' => 'Social Real Estate'];

    /** @param array<string, mixed> $input */
    public static function check(array $input, bool $isSystem): Check
    {
        $check = Validator::make($input, [
            'subject' => ['required', 'string', 'max:160'], 'blocks' => ['required', 'array', 'min:1', 'max:40'], 'blocks.*.type' => ['required', 'in:'.implode(',', self::TYPES)], 'blocks.*.text' => ['nullable', 'string', 'max:3000'],
            'blocks.*.label' => ['nullable', 'string', 'max:60'], 'blocks.*.link' => ['nullable', 'string', 'max:500', 'regex:#^(https://|/)[^\s"<>]*$#'], 'blocks.*.src' => ['nullable', 'string', 'max:300', 'regex:#^/media/[sr]/letters/[a-z0-9/_-]+\.jpg$#'], 'blocks.*.alt' => ['nullable', 'string', 'max:160'],
        ], ['subject.required' => 'Write a subject.', 'blocks.required' => 'Add at least one part.', 'blocks.*.link.regex' => 'A link starts with https:// or with / for a page of this site.']);

        return $check->after(function (Check $check) use ($input, $isSystem): void {
            $blocks = is_array($input['blocks'] ?? null) ? $input['blocks'] : [];
            $details = count(array_filter($blocks, fn (mixed $one): bool => is_array($one) && ($one['type'] ?? null) === 'details'));

            // Without them a person would get "you have a lead" and never hear which one.
            if ($isSystem && $details !== 1) {
                $check->errors()->add('blocks', 'The part "What happened" must stay in this email, once.');
            }

            if (! $isSystem && $details > 0) {
                $check->errors()->add('blocks', 'Only the emails of the platform have the part "What happened".');
            }

            foreach ($blocks as $at => $one) {
                $needs = is_array($one) ? (['heading' => 'text', 'text' => 'text', 'list' => 'text', 'box' => 'text', 'picture' => 'src', 'button' => 'label'][$one['type'] ?? ''] ?? null) : null;
                $needs !== null && trim((string) ($one[$needs] ?? '')) === '' && $check->errors()->add("blocks.{$at}.{$needs}", $needs === 'src' ? 'Choose a picture, or take this part away.' : 'Write something, or take this part away.');

                if (is_array($one) && ($one['type'] ?? null) === 'button' && trim((string) ($one['link'] ?? '')) === '') {
                    $check->errors()->add("blocks.{$at}.link", 'Where does the button go?');
                }
            }
        });
    }

    /**
     * Only what we know, so nothing else is ever kept.
     *
     * @param  list<array<string, mixed>>  $blocks
     * @return list<array<string, mixed>>
     */
    public static function tidy(array $blocks): array
    {
        return array_values(array_map(fn (array $one): array => array_filter(array_intersect_key($one, array_flip(['type', 'text', 'label', 'link', 'src', 'alt'])), fn (mixed $value): bool => $value !== null && $value !== ''), $blocks));
    }

    /** @return list<array<string, mixed>> how an email of the platform is without a change */
    public static function usual(): array
    {
        return [['type' => 'heading', 'text' => '{title}'], ['type' => 'text', 'text' => 'Hi {first},'], ['type' => 'details']];
    }

    public static function fill(string $words, Letter $letter, string $company): string
    {
        return strtr($words, ['{first}' => $letter->firstName, '{title}' => $letter->title, '{subject}' => $letter->subject, '{company}' => $company]);
    }

    /** **bold** and [words](https://...) are the only signs. Everything else is shown as it is typed. */
    public static function html(string $words): HtmlString
    {
        $safe = e($words);
        $safe = (string) preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $safe);
        $safe = (string) preg_replace_callback('#\[([^\]\n]{1,200})\]\((https://[^\s)"<>]{1,400}|/[^\s)"<>]{0,300})\)#', fn (array $part): string => '<a href="'.(str_starts_with($part[2], '/') ? e(url('/')).$part[2] : $part[2]).'" style="color:#0a58ca;font-weight:600">'.$part[1].'</a>', $safe);

        return new HtmlString(nl2br($safe));
    }

    public static function plain(string $words): string
    {
        return (string) preg_replace(['/\*\*(.+?)\*\*/s', '#\[([^\]\n]{1,200})\]\(([^\s)]+)\)#'], ['$1', '$1: $2'], $words);
    }

    /** A page of this site needs its whole address in an email. */
    public static function link(string $link): string
    {
        return str_starts_with($link, '/') ? url($link) : $link;
    }
}
