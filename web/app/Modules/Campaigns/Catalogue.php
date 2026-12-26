<?php

declare(strict_types=1);

namespace App\Modules\Campaigns;

use App\Platform\Roles\Role;

/** Every campaign, the most important first: when two fit one person on one day, the first one goes. */
final class Catalogue
{
    public const GROUPS = [
        'stay' => ['Stay in touch', 'For everyone you helped to buy or sell.'], 'buyers' => ['Buyers', 'After they came to see a home.'], 'sellers' => ['Sellers', 'They always know what happens with their home.'], 'win' => ['Win the next listing', 'For owners who may sell one day.'],
        'renters' => ['Renters', 'From the first day in the home to the next lease.'], 'landlords' => ['Landlords', 'They always know what comes next.'], 'all' => ['Everyone', 'Small signs that you think of people.'], 'customers' => ['My customers', 'For everyone who gave you a job.'],
        'supporters' => ['My supporters', 'For people who share for your group and said yes to news.'], 'network' => ['My network', 'For people who joined through you and said yes to news.'], 'sale' => ['My sale', 'For the people you choose. Each one says yes first.'], 'move' => ['My move', 'For the people you choose. Each one says yes first.'], 'members' => ['Members', 'For members who said yes to news.'],
    ];

    /**
     * What each role sees. The same campaign may stand in another group for another role.
     *
     * @return array<string, list<string>> group => campaigns
     */
    public static function for(?Role $role): array
    {
        $stay = ['birthday', 'bought', 'sold', 'anniversary', 'new-home', 'review', 'season', 'fit', 'price-update', 'quiet'];

        return match ($role) {
            Role::Agent, Role::Agency, Role::Staff => ['stay' => $stay, 'buyers' => ['visit', 'price'], 'sellers' => ['live', 'week'], 'win' => ['appraisal', 'near']],
            Role::BuyersAgent => ['stay' => array_values(array_diff($stay, ['sold', 'fit']))],
            Role::PropertyManager => ['renters' => ['moved-in', 'settled', 'lease-soon'], 'landlords' => ['landlord-lease', 'landlord-year'], 'all' => ['birthday', 'season', 'quiet']],
            Role::Advertiser => ['customers' => ['job-thanks', 'job-review', 'yearly', 'birthday', 'season']],
            Role::Community => ['supporters' => ['support-thanks', 'support-share', 'support-month', 'support-season']],
            Role::Socialiser => ['network' => ['joined', 'first-share', 'joined-year', 'network-season']],
            Role::Seller => ['sale' => ['sale-live', 'sale-open', 'sale-price', 'sale-sold']],
            Role::Buyer => ['move' => ['move-soon', 'move-day', 'move-party']],
            Role::Admin => ['members' => ['member-first', 'member-away', 'member-year', 'member-season']],
            default => [],
        };
    }

    /** @return array<string, Campaign> */
    public static function all(): array
    {
        $all = [
            new Campaign('birthday', 'gift', 'Birthday wishes', 'On their birthday', 'Everyone with a birthday', 'Happy birthday, {first}', 'Happy birthday', ['Happy birthday from all of us at {agency}. We hope your day is full of people you love, in a home that you love.', 'If there is ever anything we can do for you, just answer this email.'], isFirst: true),
            new Campaign('bought', 'key', 'Thank you for buying', 'The day after settlement', 'Everyone who bought', 'Welcome home, {first}', 'Welcome home', ['Congratulations on your new home, and thank you for trusting us on the way there.', 'The first weeks bring many small questions: keys, meters, a good plumber. Answer this email, and we help where we can.'], isFirst: true),
            new Campaign('sold', 'hand', 'Thank you for selling', 'The day after settlement', 'Everyone who sold', 'Thank you, {first}', 'Thank you', ['Your sale is complete. Thank you for choosing {agency}. It was a pleasure to work with you.', 'If you need papers from the sale, or a name for the move, just answer this email.'], isFirst: true),
            new Campaign('visit', 'home', 'Thank you for visiting', 'The day after an inspection', 'Everyone who came and may hear from you', 'Thank you for visiting {home}', 'Thank you for coming', ['Thank you for coming to see {home}. We hope you could picture yourself there.', 'What did you think of it? Your answer takes a few seconds and helps us to find what fits you.'], 'Tell us what you think', true),
            new Campaign('live', 'home', 'Your home is live', 'As soon as it is on the site', 'Sellers of a home that you sell now', 'Your home is live, {first}', 'Your home is live', ['Good news: buyers can see your home now. This is how it looks.', 'Share it with your friends and neighbours. Often the buyer is someone that somebody knows.'], isFirst: true),
            new Campaign('anniversary', 'home', 'Home anniversary', 'Each year, on the day they moved in', 'Everyone who bought', 'Happy home anniversary, {first}', '{years} in your home', ['It is {years} since you got the keys. We hope that it feels like yours in every corner.', 'Thank you again for letting us be a part of it.']),
            new Campaign('price', 'up', 'The price changed', 'When a home they saw has a lower price', 'Everyone who came and may hear from you', 'New price for {home}', 'A new price', ['You came to see {home}. The price has changed: {price}.', 'Would you like another look? Answer this email, and we find a time.']),
            new Campaign('new-home', 'home', 'How is the new home?', '30 days after settlement', 'Everyone who bought', 'How is the new home, {first}?', 'How is the new home?', ['You have been in your new home for a month. How is it going?', 'If something is on your list and you need a good tradesperson, tell us. We know a few.']),
            new Campaign('review', 'star', 'Please leave a review', '14 days after settlement', 'Everyone who bought or sold', 'A small favour, {first}?', 'How did we do?', ['Your move is two weeks behind you. How was it to work with us?', 'A few honest words help the next family to choose. Just answer this email. Thank you.']),
            new Campaign('appraisal', 'people', 'After the appraisal', '1, 7 and 30 days later', 'Owners with an appraisal who did not sell', 'Your appraisal, {first}', 'After our visit', ['Thank you for showing us your home. We enjoyed it.', 'Selling is a big step, and there is no hurry. If you have a question about the price, the time or the costs, just answer this email.']),
            new Campaign('week', 'up', 'Your week in numbers', 'Every Monday, while it is for sale', 'Sellers of a home that you sell now', 'Your week in numbers, {first}', 'Your week in numbers', ['Last week {people} looked at your home, {views} in all.', 'We call you when there is something to decide. If you have a question before that, just answer this email.']),
            new Campaign('season', 'party', 'Season greetings', 'New Year, Easter and Christmas Eve', 'Everyone who may get emails', '{season}, {first}', '{season}', ['{season} from all of us at {agency}. We wish you and the people around you a good and peaceful time.', 'Thank you for being a part of our year.']),
            new Campaign('fit', 'day', 'New homes that fit you', 'Every Thursday, only when there is one', 'Buyers whose wishes you know', 'New homes for you, {first}', 'New homes for you', ['These homes are new this week and fit what you look for.', 'Would you like to see one? Answer this email, and we find a time.']),
            new Campaign('near', 'trophy', 'Sold near you', 'The day after you sell in their suburb', 'Owners in the same suburb', 'Sold in {suburb}', 'Sold in {suburb}', ['We just sold a home near you, in {suburb}.', 'Do you wonder what this means for your own home? Answer this email, and we tell you what we see in your street. It costs nothing.']),
            new Campaign('price-update', 'up', 'Would you like a price update?', 'Once a year', 'Everyone who bought more than a year ago', 'What is happening in {suburb}, {first}', 'A price update?', ['You have been in your home for a while, and {suburb} did not stand still.', 'Would you like to know what homes like yours sell for now? Answer with "yes", and we send you an update. It costs nothing.']),
            new Campaign('quiet', 'mail', 'We have not spoken for a while', '6 months without a contact', 'Everyone with a last contact', 'How are you, {first}?', 'How are you?', ['We have not spoken for a while, and wanted to say hello.', 'Is a move, a renovation or a question about your home on your mind? Just answer this email.']),
            new Campaign('moved-in', 'key', 'Welcome to your new home', 'The day after the lease starts', 'Renters with a lease', 'Welcome to your new home, {first}', 'Welcome home', ['You have the keys now, and we hope that the first night was a good one.', 'If something does not work, tell us in the first days. A photo helps. Just answer this email.'], isFirst: true),
            new Campaign('lease-soon', 'day', 'The lease ends soon', '90 days before the end', 'Renters with a lease', 'Your lease ends on {until}', 'What would you like to do?', ['Your lease ends on {until}. There is time, so nothing is urgent.', 'Would you like to stay, or do you plan a move? Answer this email with a few words, and we take the next step with you.'], isFirst: true),
            new Campaign('landlord-lease', 'day', 'The lease of your home ends soon', '120 days before the end', 'Landlords with a lease', 'The lease of your home ends on {until}', 'Time for a plan', ['The lease of your home ends on {until}.', 'Do you want to keep it rented, move in yourself, or sell? Answer this email, and we go through it with you.'], isFirst: true),
            new Campaign('settled', 'home', 'Is everything working?', '30 days after the lease starts', 'Renters with a lease', 'Is everything working, {first}?', 'How is the home?', ['You have been in your home for a month. How is it going?', 'If something needs a repair, tell us now, while it is small. A photo helps.']),
            new Campaign('landlord-year', 'up', 'Another year', 'Each year, on the day the lease began', 'Landlords with a lease', 'Another year, {first}', 'Another year', ['Your home has been with us for another year. Thank you for your trust.', 'Would you like to look at the rent, repairs or your plans together? Answer this email, and we find a time.']),
            new Campaign('job-thanks', 'hand', 'Thank you for the job', 'The day after you win it', 'Everyone whose job you won', 'Thank you, {first}', 'Thank you', ['Thank you for choosing {agency}. We are glad to work for you.', 'If you have a question about the job or the time, just answer this email.'], isFirst: true),
            new Campaign('job-review', 'star', 'How did we do?', '14 days after you win it', 'Everyone whose job you won', 'How did we do, {first}?', 'How did we do?', ['Is everything as you hoped? If something is not right, tell us and we look at it.', 'If you are happy, a few honest words help the next family to choose. Just answer this email. Thank you.']),
            new Campaign('yearly', 'day', 'Time for a check?', 'A year after the last contact', 'Everyone with a last contact', 'Time for a check, {first}?', 'It has been a year', ['It has been a year since we last spoke.', 'Is it time for a check, a service or something new? Answer this email, and we find a day that suits you.']),
            new Campaign('support-thanks', 'hand', 'Thank you for your support', 'The day after they join', 'Supporters who said yes to news', 'Thank you for helping {agency}', 'You are one of us now', ['Thank you for supporting {agency}. It means a lot to all of us.', 'Every home that you share for us brings people to our page.'], 'See our page', true),
            new Campaign('support-share', 'people', 'A first share', '3 weeks after they join, if they did not share yet', 'Supporters who said yes to news', 'One small thing for {agency}', 'One share is enough', ['You support {agency}, and we are glad about it.', 'Did you know that you help with one press? Open a home that you like, press Share, and choose our group.'], 'See our page'),
            new Campaign('support-month', 'up', 'Our month together', 'The first Monday of each month', 'Supporters who said yes to news', 'What we did together, {first}', 'Together', ['Our supporters shared {links} homes until now, and {people} people came to look.', 'Thank you for every single one.'], 'See our page'),
            new Campaign('support-season', 'party', 'Season greetings', 'New Year, Easter and Christmas Eve', 'Supporters who said yes to news', '{season}, {first}', '{season}', ['{season} from all of us at {agency}.', 'Thank you for standing with us this year.']),
            new Campaign('joined', 'hand', 'Welcome', 'The day after they join', 'People who joined through you', 'Good to have you here, {first}', 'Good to have you here', ['It is good to see you on Social Real Estate.', 'If you want to know how something works, just answer this email. I am happy to help.'], 'Have a look around', true),
            new Campaign('first-share', 'people', 'How to start', 'After a week, if they did not share yet', 'People who joined through you', 'Your first share, {first}', 'Your first share', ['Here is how I started: open a home that a friend might like, press Share, and choose WhatsApp or Facebook.', 'It takes one minute. If you get stuck, answer this email.'], 'Open the share page'),
            new Campaign('joined-year', 'star', 'A year together', 'A year after they join', 'People who joined through you', 'A year already, {first}', 'A year already', ['You joined a year ago. Thank you for being here.', 'How is it going? Answer this email and tell me.']),
            new Campaign('network-season', 'party', 'Season greetings', 'New Year, Easter and Christmas Eve', 'People who joined through you', '{season}, {first}', '{season}', ['{season} to you and the people around you.', 'Thank you for being a part of this.']),
            new Campaign('sale-live', 'home', 'My home is for sale', 'As soon as it is on the site', 'People who said yes', '{agency} is selling a home', 'My home is for sale', ['It is on the site now: {home}.', 'Do you know someone who is looking? Send them this email. Thank you.'], isFirst: true),
            new Campaign('sale-sold', 'trophy', 'It is sold', 'As soon as it is sold', 'People who said yes', 'It is sold!', 'It is sold', ['{home} is sold. What a journey.', 'Thank you for crossing your fingers and telling others.'], isFirst: true),
            new Campaign('sale-price', 'up', 'A new price', 'When you lower the price', 'People who said yes', 'A new price for {home}', 'A new price', ['The price of {home} has changed: {price}.', 'If you know someone who was interested, now is a good time to tell them.']),
            new Campaign('sale-open', 'day', 'Open this Saturday', 'On the Thursday before', 'People who said yes', 'Open this Saturday: {home}', 'Open this Saturday', ['You can see {home} on {open}.', 'Come by, or send it to someone who is looking.']),
            new Campaign('move-day', 'key', 'My new address', 'On the day you move', 'People who said yes', '{agency} has a new address', 'We are in', ['Today is the day. This is my new address:', '{address}'], isFirst: true),
            new Campaign('move-soon', 'day', 'I am moving soon', '7 days before', 'People who said yes', '{agency} is moving', 'Moving soon', ['One more week, then I move: on {day}.', 'If you have a spare hour or some boxes, answer this email.'], isFirst: true),
            new Campaign('move-party', 'party', 'Come and see it', '30 days after', 'People who said yes', 'Come and see the new home, {first}', 'Come and see it', ['The boxes are gone, well, most of them.', 'When do you come for a coffee? Answer this email with a day.']),
            new Campaign('member-first', 'star', 'Three good first steps', '3 days after they join', 'Members who said yes to news', 'Three good first steps, {first}', 'Three good first steps', ['Welcome to Social Real Estate. Three things take five minutes and help the most:', 'Finish your profile. Save one search, so new homes come to you. Ask our assistant one question.', 'If anything is unclear, answer this email. A person reads it.'], 'Open my page', true),
            new Campaign('member-away', 'mail', 'We miss you', '60 days without a visit', 'Members who said yes to news', 'How are you, {first}?', 'Still looking?', ['We have not seen you for a while.', 'If your plans changed, that is fine. If you still look for a home or have one to sell, your page is ready.'], 'Open my page'),
            new Campaign('member-year', 'gift', 'A year with us', 'A year after they join', 'Members who said yes to news', 'A year with us, {first}', 'A year with us', ['You joined a year ago today. Thank you.', 'What should we do better? Answer this email. We read every word.']),
            new Campaign('member-season', 'party', 'Season greetings', 'New Year, Easter and Christmas Eve', 'Members who said yes to news', '{season}, {first}', '{season}', ['{season} from everyone at {agency}.', 'Thank you for being here.']),
        ];

        return array_combine(array_map(fn (Campaign $one): string => $one->key, $all), $all);
    }
}
