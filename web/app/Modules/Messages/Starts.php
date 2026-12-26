<?php

declare(strict_types=1);

namespace App\Modules\Messages;

/** Emails to start from, so nobody begins with an empty page. */
final class Starts
{
    public const ALL = [
        'news' => ['name' => 'What is new', 'about' => 'Tell people about something new.', 'subject' => 'New on Social Real Estate', 'blocks' => [
            ['type' => 'heading', 'text' => 'Something new for you'], ['type' => 'text', 'text' => 'Hi {first},'], ['type' => 'text', 'text' => 'Write in two sentences what is new and why it helps.'], ['type' => 'list', 'text' => "The first thing they can do\nThe second thing\nThe third thing"], ['type' => 'button', 'label' => 'See it now', 'link' => '/dashboard'],
        ]],
        'tips' => ['name' => 'Tips', 'about' => 'Three short tips for one role.', 'subject' => 'Three tips for you, {first}', 'blocks' => [
            ['type' => 'heading', 'text' => 'Three tips that take a minute'], ['type' => 'text', 'text' => 'Hi {first},'], ['type' => 'box', 'text' => "**Tip 1**\nWrite the tip here."], ['type' => 'box', 'text' => "**Tip 2**\nWrite the tip here."], ['type' => 'box', 'text' => "**Tip 3**\nWrite the tip here."], ['type' => 'button', 'label' => 'Open my page', 'link' => '/dashboard'],
        ]],
        'event' => ['name' => 'An event', 'about' => 'Invite people to a day, a call or an open home week.', 'subject' => 'You are invited', 'blocks' => [
            ['type' => 'heading', 'text' => 'You are invited'], ['type' => 'text', 'text' => 'Hi {first},'], ['type' => 'text', 'text' => 'Say in one sentence what it is and who it is for.'], ['type' => 'box', 'text' => "**When:** day and time\n**Where:** place or link\n**Cost:** free"], ['type' => 'button', 'label' => 'Tell me more', 'link' => '/help'],
        ]],
        'empty' => ['name' => 'Empty', 'about' => 'Only a greeting. You add the rest.', 'subject' => 'Write a subject', 'blocks' => [['type' => 'heading', 'text' => 'Write a heading'], ['type' => 'text', 'text' => 'Hi {first},']]],
    ];
}
