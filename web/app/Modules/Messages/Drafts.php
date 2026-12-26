<?php

declare(strict_types=1);

namespace App\Modules\Messages;

/** Reads the answer of the AI into the parts of an email. Only words and links to our own pages get through. */
final class Drafts
{
    public const RULES = 'You write one email from Social Real Estate, an Australian property website, to its members. Plain, short, warm words. Australian spelling. Answer in exactly this form: the first line is "SUBJECT: " and a subject of at most 60 letters. Then the email: "# " starts the heading, "- " starts each line of a list, "> " starts a tip in a box, and "[button] words | /page" makes one button. Other lines are short paragraphs. Start with "Hi {first},". Use one heading and one button. Pages you may use: /search, /share, /share/invite, /saved, /tasks, /messages, /leads, /listings, /packages, /help, /dashboard. Never promise money, returns, prices or legal results. Invent no numbers, names, dates or offers: if one is missing, write [fill in]. Output only the email.';

    /** @return array{subject: string, blocks: list<array<string, string>>}|null null when it is not an email */
    public static function read(string $text): ?array
    {
        $subject = '';
        $blocks = [];

        foreach (preg_split('/\R/', trim($text)) ?: [] as $line) {
            $line = trim($line);
            $last = count($blocks) - 1;

            if ($line === '') {
                continue;
            }

            if (preg_match('/^\**subject:\**\s*(.+)$/i', $line, $found) === 1) {
                $subject = mb_substr(trim($found[1], ' *'), 0, 160);
            } elseif (preg_match('/^#+\s*(.+)$/', $line, $found) === 1) {
                $blocks[] = ['type' => 'heading', 'text' => trim($found[1], ' *')];
            } elseif (preg_match('/^\[button\]\s*(.+?)\s*\|\s*(\/[a-z\/-]*)\s*$/i', $line, $found) === 1) {
                $blocks[] = ['type' => 'button', 'label' => mb_substr($found[1], 0, 60), 'link' => $found[2]];
            } elseif (preg_match('/^[-*•]\s+(.+)$/u', $line, $found) === 1) {
                if ($last >= 0 && $blocks[$last]['type'] === 'list') {
                    $blocks[$last] = ['type' => 'list', 'text' => ($blocks[$last]['text'] ?? '')."\n{$found[1]}"];
                } else {
                    $blocks[] = ['type' => 'list', 'text' => $found[1]];
                }
            } elseif (str_starts_with($line, '>')) {
                $blocks[] = ['type' => 'box', 'text' => trim($line, '> ')];
            } else {
                $blocks[] = ['type' => 'text', 'text' => $line];
            }
        }

        return $subject === '' || count($blocks) < 2 ? null : ['subject' => $subject, 'blocks' => array_slice($blocks, 0, 30)];
    }
}
