<?php

declare(strict_types=1);

namespace App\Modules\Sharing;

/** Ten posts for each kind of member, to invite people. They say what Social Real Estate does, and never that anyone earns money by joining. */
final class Invites
{
    /** Who the post is for, and the page it leads to. */
    public const WHO = ['agents' => 'Agents', 'buyers' => 'Buyers', 'community' => 'Community groups', 'sellers' => 'Sellers', 'socialisers' => 'Socialisers'];

    /** @var array<string, list<array{string, string, string, string}>> the words on the picture, the line under them, and two short paragraphs */
    private const POSTS = [
        'agents' => [
            ['Let your next listing make friends.', 'Local people share your homes with people they know.', 'Most buyers hear about a home from somebody they trust. On Social Real Estate, local people share your listings with the people they know, and you see who came.', 'Would your next listing do better with a whole suburb talking about it?'],
            ['Keep your CRM. Add a crowd.', 'Your homes come in by themselves, with nothing to type twice.', 'Already typing every listing into a CRM? Good. Social Real Estate reads it from there, so your homes appear by themselves.', 'What would you do with the time you get back?'],
            ['Know who to call first.', 'Leads in one board, with the most urgent one on top.', 'Leads from everywhere, in one simple board. The person who has waited longest is on top, and a reply is one press away.', 'How long does a buyer wait for your first answer today?'],
            ['Show sellers who really looked.', 'A clear report on every home, ready to send.', 'Sellers ask one thing: who looked at my home? Now you can show them. Views, questions, visits and shares, in one page they understand.', 'What do you show at your listing presentation?'],
            ['Open homes without the clipboard.', 'Visitors check in on their phone. You follow up the same day.', 'Open homes should be about people, not paper. Visitors check in with their phone, and your follow-up list is ready before you lock the door.', 'Still reading handwriting on Saturday night?'],
            ['One price. Shown to everyone.', 'No suburb guesswork. See what a listing costs before you start.', 'What a listing costs should not be a secret. On Social Real Estate the prices are public, and you see the total first.', 'When did you last see a price list for property marketing?'],
            ['Your own page, made for sharing.', 'Your homes, your suburbs and how you help the community.', 'Every agent gets a page of their own: homes, suburbs and how they help the local community. Share it once, and it stays up to date.', 'What do people find when they look you up?'],
            ['Local groups can win when you sell.', 'Support a club or a school with the homes you list.', 'A sale can do more than change an address. Agents on Social Real Estate can support a local club, school or charity with the homes they list.', 'Which group in your area would you choose?'],
            ['Write the ad in one minute.', 'AI writes the first words. You check, change and publish.', 'A blank page is the slowest part of a listing. AI writes the first draft from the facts, you check it and change it, and nothing goes out without your yes.', 'How long did your last listing text take?'],
            ['Agents, meet the people who share.', 'Real estate, by word of mouth.', 'Word of mouth always was the best marketing in real estate. Social Real Estate gives it a home, with a link for every person and numbers you can see.', 'Want to have a look around?'],
        ],
        'buyers' => [
            ['Say what you want. In your own words.', 'Try: 3 bed with a shed under $900k.', 'Tired of ticking boxes? Type it the way you would say it: 3 bed with a shed under $900k. Social Real Estate finds the homes that fit.', 'What would you type?'],
            ['Search less. Hear first.', 'Save a search and get a message when the right home comes.', 'Looking for a home should not be a second job. Save your search once and hear about it when a home fits.', 'Is anyone you know still looking every evening?'],
            ['Buying together? Look together.', 'Share a folder of homes with your family.', 'Half the fun is showing each other. Put homes in a shared folder, and everyone in the family can say what they think.', 'Who do you ask before you buy?'],
            ['See the schools before the kitchen.', 'Every home shows the schools around it.', 'For many families the school comes first. Each home shows the schools around it, so you know before you visit.', 'What do you check first?'],
            ['Your Saturday, planned.', 'Choose your open homes and see them in one list.', 'Five open homes on one Saturday? Choose them, and they stand in one list with their times.', 'What was the most homes you saw in one day?'],
            ['Compare homes side by side.', 'Price, rooms, land and extras in one view.', 'Was it the first or the second home that had the big garage? Put them side by side and see the difference.', 'What matters most to you?'],
            ['Ask now. Get an answer here.', 'Your questions and answers stay in one place.', 'No more searching for that email. Ask the agent on the page, and the whole conversation stays in one place.', 'What do you always forget to ask?'],
            ['Map the streets you love.', 'Draw an area and see only the homes inside.', 'You know exactly which streets you want. Draw around them on the map, and see only the homes inside.', 'Which corner of town would you draw?'],
            ['Real people behind every home.', 'See the agent, their homes and their suburbs.', 'A home comes with a person. See who the agent is, which suburbs they work in and what they sold before you call.', 'How do you choose who to trust?'],
            ['Know someone who is looking?', 'Send them a better way to find a home.', 'We all know somebody who is looking for a home. Send them this: search in plain words, save with the family, hear first.', 'Who comes to mind?'],
        ],
        'community' => [
            ['Your club can raise money from homes.', 'Share homes. Support what you care about.', 'Sausage sizzles are great. This works all year: members share homes with people they know, and the group can raise money when it leads to something.', 'What is your group saving for?'],
            ['One link. The whole club behind it.', 'Every member shares for the same goal.', 'One group, many helpers. Everybody shares with their own link, and it all counts for the same goal.', 'How many people would help your group?'],
            ['See what everyone brought.', 'A page for your group, with the total for all to see.', 'People help more when they can see it working. Your group gets a page with its goal and what everyone brought.', 'What goal would you put on top?'],
            ['No door knocking. No raffle books.', 'Members only share what their friends may like.', 'Not everyone likes to knock on doors. Sharing a home with a friend who is looking is easier, and more useful.', 'Which fundraiser would you happily never do again?'],
            ['For schools, clubs and charities.', 'We check every group before it starts.', 'Schools, sports clubs, charities: every group is checked by a person before it starts, so people know who they help.', 'Who should we tell about this?'],
            ['Turn small talk into support.', 'Someone always knows someone who is moving.', 'At the side of the field, somebody always knows somebody who is moving. Now that talk can help the club too.', 'What do people talk about at your club?'],
            ['Local homes. Local good.', 'What is sold here can help here.', 'Homes are sold in our town every week. What if some of that did something good right here?', 'Where would it help most?'],
            ['Set a goal. Watch it grow.', 'New shirts, a new roof, a trip: you choose.', 'New shirts, a new roof or a trip for the team. Choose the goal, share it, and watch the bar move.', 'What would make the biggest difference this year?'],
            ['Ready-made posts for your members.', 'Choose, share, done.', 'Your members do not have to be writers. The posts and pictures are ready. Choose one, share it, done.', 'Who in your group is always on their phone?'],
            ['Does your group know about this?', 'It is free to join.', 'Joining is free for community groups, and it takes a few minutes. We check the group, and then you can start.', 'Will you show this at your next meeting?'],
        ],
        'sellers' => [
            ['Selling? Let people talk about it.', 'Your home, shared by people who know people.', 'The right buyer may be a friend of a friend. On Social Real Estate local people share your home with the people they know.', 'Who would you tell first?'],
            ['See who looked at your home.', 'Views, questions and visits, in plain numbers.', 'Waiting for the phone to ring is hard. See for yourself how many people looked, asked and came.', 'What would you like to know each week?'],
            ['Compare agents before you call.', 'Homes, suburbs and results next to each other.', 'Choosing an agent is a big decision. Put up to four next to each other and see their homes, suburbs and results.', 'How did you choose your last agent?'],
            ['With an agent or on your own.', 'You choose how you sell.', 'Some people want an agent beside them. Some want to do it themselves. You can do both here, and change your mind.', 'Which one are you?'],
            ['Get your home ready in a weekend.', 'A simple list of what to do first.', 'A tidy garden, a bright hall, good photos. A short list shows what to do first before your home goes online.', 'What is the first thing you notice in a home?'],
            ['Offers you can follow.', 'Every step is written down, for both sides.', 'Offers can feel like a black box. Here each step is written down, so you know what happened and what comes next.', 'What worried you most when you sold?'],
            ['Your sale can help a local group.', 'Choose a club, a school or a charity.', 'Moving on, and leaving something good behind. When you sell, you can choose a local group to support.', 'Which one would you choose?'],
            ['Know the price before you start.', 'What it costs to list, on one public page.', 'What does it cost to list a home? It is on one public page, and you see the total first.', 'Should it not always be like that?'],
            ['Good photos. Real words.', 'Your home, shown as it is.', 'No tricks and no "must be seen". Good photos, clear facts and honest words sell a home.', 'What do you love most about your home?'],
            ['Thinking of selling next year?', 'Have a look now. There is nothing to sign.', 'Not ready yet? That is fine. Look at homes near you, see what sold and get to know the agents first.', 'Would you move away or stay close?'],
        ],
        'socialisers' => [
            ['You know people. People need homes.', 'Share a home with somebody who may love it.', 'You know somebody who is looking. Everybody does. Share a home with them and see who opened your link.', 'Who are you thinking of right now?'],
            ['Share the homes you would show anyway.', 'Your own link remembers who came from you.', 'You already send your friends that beautiful house down the road. Now your own link remembers that they came from you.', 'Which home would you send today?'],
            ['Posts that are ready to go.', 'A picture, the words and your link.', 'No idea what to write? The picture, the words and your link are ready. Choose a home, choose where, and post.', 'Facebook, Instagram or WhatsApp?'],
            ['Homes with a story to share today.', 'New today, open on Saturday, just sold.', 'Every day there is a reason to share: a new home, a new price, an open home on Saturday. You see them on one page.', 'What would your friends stop for?'],
            ['See how far your share went.', 'Opened, asked, visited: you see each step.', 'Ever wonder if anybody read your post? See who opened your link, asked a question or came to visit.', 'Curious?'],
            ['Help your club with your phone.', 'Share for yourself, or for a group you love.', 'Five minutes on your phone can help your club. Choose the group you share for, and every link counts for them.', 'Which group would you help?'],
            ['No selling. Just sharing.', 'The agent does the rest.', 'You do not have to sell anything, and you never handle a deal. You share, and the agent does the rest.', 'Could you do that over a cup of coffee?'],
            ['Know your suburb? That is worth sharing.', 'You know which street is quiet and where the coffee is good.', 'You know which street is quiet, where the dog park is and who makes the best coffee. That is what people want to hear.', 'What would you tell a new neighbour?'],
            ['Made for people who love homes.', 'Look, save, share. It is free to join.', 'If you look at homes for fun, you are not alone. Look, save the ones you love and share them. It is free to join.', 'What was the last home you showed somebody?'],
            ['Bring a friend who loves homes.', 'More people, more homes find their buyer.', 'Some people always know which house is for sale. Send this to that friend.', 'You know exactly who I mean, right?'],
        ],
    ];

    /** @return list<array{key: string, who: string, title: string, about: string}> */
    public static function all(): array
    {
        $found = [];

        foreach (self::POSTS as $who => $posts) {
            foreach ($posts as $at => [$title, $about]) {
                $found[] = ['key' => $who.'-'.($at + 1), 'who' => $who, 'title' => $title, 'about' => $about];
            }
        }

        return $found;
    }

    /** @return array{key: string, who: string, at: int, title: string, about: string, words: string, ask: string}|null */
    public static function find(string $key): ?array
    {
        $post = preg_match('/^([a-z]+)-(\d{1,2})$/', $key, $part) === 1 ? (self::POSTS[$part[1]][(int) $part[2] - 1] ?? null) : null;

        return $post === null ? null : ['key' => $key, 'who' => $part[1], 'at' => (int) $part[2] - 1, 'title' => $post[0], 'about' => $post[1], 'words' => $post[2], 'ask' => $post[3]];
    }

    /** @return array<string, string> words for each place */
    public static function texts(string $key): array
    {
        $post = self::find($key);

        return $post === null ? [] : ['facebook' => "{$post['words']}\n\n{$post['ask']}", 'instagram' => "{$post['title']}\n{$post['about']}\n\n{$post['ask']}", 'text' => "{$post['title']} {$post['about']}"];
    }
}
