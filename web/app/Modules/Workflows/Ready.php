<?php

declare(strict_types=1);

namespace App\Modules\Workflows;

use App\Platform\Roles\Role;
use Illuminate\Support\Str;

/** Workflows that work at once. Someone reads one, changes what they like, and switches it on. */
final class Ready
{
    /** @return array<string, array{name: string, about: string, sign: string, roles: list<string>|null, trigger: string, is_team: bool, checks: list<array<string, mixed>>, steps: list<array<string, mixed>>, clock: array<string, mixed>|null, words: string}> */
    public static function all(): array
    {
        return [
            'fast-answer' => ['name' => 'Answer new leads in the evening', 'about' => 'People who ask after work hear from you at once, and you call them in the morning.', 'sign' => 'send', 'roles' => ['agent', 'property-manager', 'buyers-agent', 'agency', 'staff'], 'trigger' => 'lead.new', 'is_team' => false, 'checks' => [['what' => 'hours', 'is' => 'out', 'from' => '08:00', 'to' => '18:00']], 'steps' => [['type' => 'answer', 'words' => 'Hi {first}, thank you for asking about {home}. I am away from my desk now, and I call you tomorrow morning. Is there a time that suits you?'], ['type' => 'wait', 'n' => 1, 'unit' => 'morning'], ['type' => 'check', 'is' => 'unread'], ['type' => 'task', 'to' => 'me', 'words' => 'Call back: {news}', 'days' => 0, 'urgent' => true]], 'clock' => null, 'words' => 'answer reply evening night weekend lead away automatic after hours'],
            'no-lead-lost' => ['name' => 'No lead is forgotten', 'about' => 'Nobody looked at a new lead for two hours? You get a task. After a day, a second reminder.', 'sign' => 'bell', 'roles' => ['agent', 'property-manager', 'buyers-agent', 'agency', 'staff'], 'trigger' => 'lead.new', 'is_team' => false, 'checks' => [], 'steps' => [['type' => 'wait', 'n' => 2, 'unit' => 'hours'], ['type' => 'check', 'is' => 'unread'], ['type' => 'task', 'to' => 'me', 'words' => 'Answer this lead: {news}', 'days' => 0, 'urgent' => true], ['type' => 'wait', 'n' => 1, 'unit' => 'days'], ['type' => 'check', 'is' => 'unread'], ['type' => 'tell', 'to' => 'me', 'words' => 'Still waiting since yesterday: {news}']], 'clock' => null, 'words' => 'forget reminder lead unanswered waiting follow up'],
            'team-watch' => ['name' => 'See when a lead of the team waits', 'about' => 'A lead of anyone in your team lies there for an hour? You hear it, with the name.', 'sign' => 'team', 'roles' => ['agency', 'staff'], 'trigger' => 'lead.new', 'is_team' => true, 'checks' => [], 'steps' => [['type' => 'wait', 'n' => 1, 'unit' => 'hours'], ['type' => 'check', 'is' => 'unread'], ['type' => 'tell', 'to' => 'me', 'words' => '{who} did not look at this yet: {news}'], ['type' => 'tell', 'to' => 'them', 'words' => 'Please look at this lead now: {news}']], 'clock' => null, 'words' => 'team colleague agent lead slow owner manager'],
            'visit-ready' => ['name' => 'Get ready for a visit', 'about' => 'Someone books? You get the list of what to take.', 'sign' => 'home', 'roles' => ['agent', 'property-manager', 'buyers-agent', 'agency', 'staff'], 'trigger' => 'visit.any', 'is_team' => false, 'checks' => [['what' => 'words', 'is' => 'not', 'value' => 'cancel']], 'steps' => [['type' => 'task', 'to' => 'me', 'words' => 'Prepare the visit: {news}', 'days' => 1, 'urgent' => false]], 'clock' => null, 'words' => 'visit inspection open home prepare booking'],
            'visit-lost' => ['name' => 'Win back a cancelled visit', 'about' => 'A visit is cancelled? The next morning you get a task to offer another time.', 'sign' => 'home', 'roles' => ['agent', 'property-manager', 'buyers-agent', 'agency', 'staff'], 'trigger' => 'visit.off', 'is_team' => false, 'checks' => [], 'steps' => [['type' => 'wait', 'n' => 1, 'unit' => 'morning'], ['type' => 'task', 'to' => 'me', 'words' => 'Offer another time: {news}', 'days' => 0, 'urgent' => false]], 'clock' => null, 'words' => 'cancel cancelled visit inspection again'],
            'chosen' => ['name' => 'A new seller: start well', 'about' => 'An owner chooses you? Three tasks for the first week.', 'sign' => 'home', 'roles' => ['agent', 'agency'], 'trigger' => 'sale.chosen', 'is_team' => false, 'checks' => [], 'steps' => [['type' => 'task', 'to' => 'me', 'words' => 'Call the owner and thank them', 'days' => 0, 'urgent' => true], ['type' => 'task', 'to' => 'me', 'words' => 'Send the agency agreement', 'days' => 1, 'urgent' => false], ['type' => 'task', 'to' => 'me', 'words' => 'Book the photographer', 'days' => 3, 'urgent' => false]], 'clock' => null, 'words' => 'seller owner chosen listing onboarding checklist new listing'],
            'week-start' => ['name' => 'Plan my week', 'about' => 'Each Monday at 8 you get one task: look at leads, visits and late tasks.', 'sign' => 'clock', 'roles' => null, 'trigger' => 'time.week', 'is_team' => false, 'checks' => [], 'steps' => [['type' => 'task', 'to' => 'me', 'words' => 'Plan the week: late tasks, visits and people who wait', 'days' => 0, 'urgent' => false]], 'clock' => ['at' => '08:00', 'days' => [1]], 'words' => 'week monday plan every morning day schedule'],
            'month-numbers' => ['name' => 'Look at the numbers', 'about' => 'On the first of each month: a task to read your results.', 'sign' => 'clock', 'roles' => ['agency', 'agent', 'advertiser', 'admin', 'property-manager', 'buyers-agent'], 'trigger' => 'time.month', 'is_team' => false, 'checks' => [], 'steps' => [['type' => 'task', 'to' => 'me', 'words' => 'Read the results of last month and choose one thing to do better', 'days' => 2, 'urgent' => false]], 'clock' => ['at' => '09:00', 'day' => 1], 'words' => 'month monthly report numbers results'],
            'share-week' => ['name' => 'Share one home each Friday', 'about' => 'A small habit that earns. You get a reminder at 5 pm.', 'sign' => 'clock', 'roles' => ['socialiser', 'community', 'buyer'], 'trigger' => 'time.week', 'is_team' => false, 'checks' => [], 'steps' => [['type' => 'tell', 'to' => 'me', 'words' => 'Share one home with a friend today. It takes a minute.']], 'clock' => ['at' => '17:00', 'days' => [5]], 'words' => 'share friday remind weekly earn'],
            'offer-news' => ['name' => 'Never miss news about an offer', 'about' => 'You did not look within an hour? We tell you again.', 'sign' => 'bell', 'roles' => ['buyer', 'seller', 'agent', 'agency', 'buyers-agent'], 'trigger' => 'offer.any', 'is_team' => false, 'checks' => [], 'steps' => [['type' => 'wait', 'n' => 1, 'unit' => 'hours'], ['type' => 'check', 'is' => 'unread'], ['type' => 'tell', 'to' => 'me', 'words' => 'Please look now: {news}']], 'clock' => null, 'words' => 'offer price bid news missed'],
            'agent-answers' => ['name' => 'Compare agents calmly', 'about' => 'An agent answers you? You get a task to compare, two days later.', 'sign' => 'home', 'roles' => ['seller'], 'trigger' => 'sale.answer', 'is_team' => false, 'checks' => [], 'steps' => [['type' => 'wait', 'n' => 2, 'unit' => 'days'], ['type' => 'task', 'to' => 'me', 'words' => 'Compare the agents who answered, and choose one', 'days' => 1, 'urgent' => false]], 'clock' => null, 'words' => 'agent compare choose answer seller'],
            'rent-next' => ['name' => 'Applications: answer in a day', 'about' => 'A new application? A task for today, so good tenants do not leave.', 'sign' => 'home', 'roles' => ['property-manager', 'agency', 'agent', 'staff'], 'trigger' => 'rent.any', 'is_team' => false, 'checks' => [], 'steps' => [['type' => 'task', 'to' => 'me', 'words' => 'Read and answer: {news}', 'days' => 0, 'urgent' => false]], 'clock' => null, 'words' => 'rent rental application tenant'],
            'business-lead' => ['name' => 'Thank everyone who asks', 'about' => 'A new lead from your advert gets a friendly answer at once.', 'sign' => 'send', 'roles' => ['advertiser'], 'trigger' => 'lead.new', 'is_team' => false, 'checks' => [], 'steps' => [['type' => 'answer', 'words' => 'Hi {first}, thank you for asking. I read this myself and write to you today.'], ['type' => 'task', 'to' => 'me', 'words' => 'Answer: {news}', 'days' => 0, 'urgent' => true]], 'clock' => null, 'words' => 'advert business answer lead thank'],
            'money-in' => ['name' => 'Smile when you earn', 'about' => 'A reward comes? You get a reminder to thank the friend.', 'sign' => 'bell', 'roles' => ['socialiser', 'community'], 'trigger' => 'reward.any', 'is_team' => false, 'checks' => [], 'steps' => [['type' => 'task', 'to' => 'me', 'words' => 'Thank the friend who helped: {news}', 'days' => 1, 'urgent' => false]], 'clock' => null, 'words' => 'reward money earn thank friend'],
            'hq-joined' => ['name' => 'Welcome new people', 'about' => 'Someone starts with a new role? HQ calls agencies in the first week.', 'sign' => 'team', 'roles' => ['admin'], 'trigger' => 'sre.joined', 'is_team' => false, 'checks' => [['what' => 'words', 'is' => 'has', 'value' => 'Agency owner']], 'steps' => [['type' => 'wait', 'n' => 2, 'unit' => 'days'], ['type' => 'task', 'to' => 'me', 'words' => 'Call them and ask how it goes: {news}', 'days' => 1, 'urgent' => false]], 'clock' => null, 'words' => 'join joined welcome new agency member onboarding'],
            'hq-late' => ['name' => 'Work that waits at HQ', 'about' => 'Something waits too long, and nobody looked for an hour? It becomes a task.', 'sign' => 'bell', 'roles' => ['admin'], 'trigger' => 'work.late', 'is_team' => false, 'checks' => [], 'steps' => [['type' => 'wait', 'n' => 1, 'unit' => 'hours'], ['type' => 'check', 'is' => 'unread'], ['type' => 'task', 'to' => 'me', 'words' => 'Do now: {news}', 'days' => 0, 'urgent' => true]], 'clock' => null, 'words' => 'late waiting work approval'],
            'hq-sold' => ['name' => 'Every sale is a story', 'about' => 'A home is sold? A task to ask the agent for a review and a photo.', 'sign' => 'home', 'roles' => ['admin'], 'trigger' => 'sre.sold', 'is_team' => false, 'checks' => [], 'steps' => [['type' => 'wait', 'n' => 3, 'unit' => 'days'], ['type' => 'task', 'to' => 'me', 'words' => 'Ask for a few words and a photo: {news}', 'days' => 2, 'urgent' => false]], 'clock' => null, 'words' => 'sold sale review story marketing'],
        ];
    }

    /**
     * @param  array<string, Trigger>  $triggers
     * @return array<string, array<string, mixed>>
     */
    public static function for(Role $role, array $triggers): array
    {
        return array_filter(self::all(), fn (array $one): bool => isset($triggers[$one['trigger']]) && ($one['roles'] === null || in_array($role->value, $one['roles'], true)));
    }

    /**
     * The ready ones that look most like what someone typed. No AI is needed for this.
     *
     * @param  array<string, array<string, mixed>>  $ready
     * @return list<string>
     */
    public static function like(string $words, array $ready): array
    {
        $typed = array_unique(array_filter(preg_split('/[^a-z]+/', Str::lower($words)) ?: [], fn (string $word): bool => strlen($word) > 3));
        $marks = [];

        foreach ($ready as $key => $one) {
            $about = array_unique(preg_split('/[^a-z]+/', Str::lower("{$one['words']} {$one['name']} {$one['about']}")) ?: []);
            $same = array_filter($typed, fn (string $word): bool => array_filter($about, fn (string $other): bool => strlen($other) > 3 && (str_starts_with($word, $other) || str_starts_with($other, $word))) !== []);
            $same === [] || $marks[$key] = count($same);
        }

        arsort($marks);

        return array_slice(array_keys($marks), 0, 3);
    }
}
