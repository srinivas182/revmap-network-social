<?php

declare(strict_types=1);

namespace App\Modules\Shield;

/** What to do when personal details may have got out, in order, and who does it. A lawyer reads this before launch. */
final class BreachPlan
{
    /** The law gives 30 days to find out if a suspected breach must be reported. */
    public const DAYS = 30;

    public const PEOPLE = ['lead' => 'Leads', 'tech' => 'Stops it', 'legal' => 'Knows the law', 'words' => 'Talks to people'];

    /** @return list<array{key: string, stage: string, who: string, title: string, help: string, hours: int}> hours after we knew */
    public static function steps(): array
    {
        return array_values(array_map(fn (array $one): array => ['key' => $one[0], 'stage' => $one[1], 'who' => $one[2], 'title' => $one[3], 'help' => $one[4], 'hours' => $one[5]], [
            ['call', 'Stop it', 'lead', 'Call the other three people', 'Use the phone, not email: the thief may read it.', 1],
            ['close', 'Stop it', 'tech', 'Close the way in', 'Sign out the account, close the address, take back the key, or switch the part off in Modules.', 2],
            ['keep', 'Stop it', 'tech', 'Keep the evidence', 'Make a backup now, and save the logs. Do not clean anything yet.', 3],
            ['keys', 'Stop it', 'tech', 'Change every key that may be known', 'Start with money, email and the database.', 6],
            ['what', 'Find out', 'tech', 'Write down whose details, and which', 'Names, contact, bank, ID, messages. How many people. From when to when.', 24],
            ['harm', 'Find out', 'legal', 'Can it do serious harm to anyone?', 'Think of bank details, ID, and people who hide from someone. Write the reason down, also when the answer is no.', 72],
            ['police', 'Find out', 'lead', 'Tell the police and the cyber centre', 'Report it at cyber.gov.au. Call the insurance too.', 24],
            ['regulator', 'Tell people', 'legal', 'Tell the privacy regulator (OAIC)', 'As soon as we believe that it can do serious harm. Use the form at oaic.gov.au.', 96],
            ['members', 'Tell people', 'words', 'Tell the people it is about', 'What happened, which details, what they should do now, and whom they can call. In plain words.', 96],
            ['agencies', 'Tell people', 'words', 'Tell agencies and partners', 'Those whose clients are touched, and Stripe, Airwallex or the CRM company if it is about them.', 96],
            ['mend', 'Learn', 'tech', 'Mend the cause, with a test', 'So the same hole cannot come back.', 336],
            ['learn', 'Learn', 'lead', 'Write what we learned', 'What went well, what was slow, and what we change. Then practise again.', 720],
        ]));
    }
}
