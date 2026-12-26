<?php

declare(strict_types=1);

namespace App\Modules\Campaigns;

use App\Platform\Roles\Role;

/** Every campaign, the most important first: when two fit one person on one day, the first one goes. */
final class Catalogue
{
    public const GROUPS = ['stay' => ['Stay in touch', 'For everyone you helped to buy or sell.'], 'buyers' => ['Buyers', 'After they came to see a home.'], 'sellers' => ['Sellers', 'They always know what happens with their home.'], 'win' => ['Win the next listing', 'For owners who may sell one day.']];

    /** @return list<string> the groups of one role */
    public static function groups(?Role $role): array
    {
        return match ($role) {
            Role::Agent, Role::Agency, Role::Staff => ['stay', 'buyers', 'sellers', 'win'], Role::BuyersAgent => ['stay'], default => [],
        };
    }

    /** @return array<string, Campaign> */
    public static function all(): array
    {
        $all = [
            new Campaign('birthday', 'stay', 'gift', 'Birthday wishes', 'On their birthday', 'Everyone with a birthday', 'Happy birthday, {first}', 'Happy birthday', ['Happy birthday from all of us at {agency}. We hope your day is full of people you love, in a home that you love.', 'If there is ever anything we can do for you, just answer this email.'], isFirst: true),
            new Campaign('bought', 'stay', 'key', 'Thank you for buying', 'The day after settlement', 'Everyone who bought', 'Welcome home, {first}', 'Welcome home', ['Congratulations on your new home, and thank you for trusting us on the way there.', 'The first weeks bring many small questions: keys, meters, a good plumber. Answer this email, and we help where we can.'], isFirst: true),
            new Campaign('sold', 'stay', 'hand', 'Thank you for selling', 'The day after settlement', 'Everyone who sold', 'Thank you, {first}', 'Thank you', ['Your sale is complete. Thank you for choosing {agency}. It was a pleasure to work with you.', 'If you need papers from the sale, or a name for the move, just answer this email.'], isFirst: true),
            new Campaign('visit', 'buyers', 'home', 'Thank you for visiting', 'The day after an inspection', 'Everyone who came and may hear from you', 'Thank you for visiting {home}', 'Thank you for coming', ['Thank you for coming to see {home}. We hope you could picture yourself there.', 'What did you think of it? Your answer takes a few seconds and helps us to find what fits you.'], 'Tell us what you think', true),
            new Campaign('live', 'sellers', 'home', 'Your home is live', 'As soon as it is on the site', 'Sellers of a home that you sell now', 'Your home is live, {first}', 'Your home is live', ['Good news: buyers can see your home now. This is how it looks.', 'Share it with your friends and neighbours. Often the buyer is someone that somebody knows.'], isFirst: true),
            new Campaign('anniversary', 'stay', 'home', 'Home anniversary', 'Each year, on the day they moved in', 'Everyone who bought', 'Happy home anniversary, {first}', '{years} in your home', ['It is {years} since you got the keys. We hope that it feels like yours in every corner.', 'Thank you again for letting us be a part of it.']),
            new Campaign('price', 'buyers', 'up', 'The price changed', 'When a home they saw has a lower price', 'Everyone who came and may hear from you', 'New price for {home}', 'A new price', ['You came to see {home}. The price has changed: {price}.', 'Would you like another look? Answer this email, and we find a time.']),
            new Campaign('new-home', 'stay', 'home', 'How is the new home?', '30 days after settlement', 'Everyone who bought', 'How is the new home, {first}?', 'How is the new home?', ['You have been in your new home for a month. How is it going?', 'If something is on your list and you need a good tradesperson, tell us. We know a few.']),
            new Campaign('review', 'stay', 'star', 'Please leave a review', '14 days after settlement', 'Everyone who bought or sold', 'A small favour, {first}?', 'How did we do?', ['Your move is two weeks behind you. How was it to work with us?', 'A few honest words help the next family to choose. Just answer this email. Thank you.']),
            new Campaign('appraisal', 'win', 'people', 'After the appraisal', '1, 7 and 30 days later', 'Owners with an appraisal who did not sell', 'Your appraisal, {first}', 'After our visit', ['Thank you for showing us your home. We enjoyed it.', 'Selling is a big step, and there is no hurry. If you have a question about the price, the time or the costs, just answer this email.']),
            new Campaign('week', 'sellers', 'up', 'Your week in numbers', 'Every Monday, while it is for sale', 'Sellers of a home that you sell now', 'Your week in numbers, {first}', 'Your week in numbers', ['Last week {people} looked at your home, {views} in all.', 'We call you when there is something to decide. If you have a question before that, just answer this email.']),
            new Campaign('season', 'stay', 'party', 'Season greetings', 'New Year, Easter and Christmas Eve', 'Everyone who may get emails', '{season}, {first}', '{season}', ['{season} from all of us at {agency}. We wish you and the people around you a good and peaceful time.', 'Thank you for being a part of our year.']),
            new Campaign('fit', 'stay', 'day', 'New homes that fit you', 'Every Thursday, only when there is one', 'Buyers whose wishes you know', 'New homes for you, {first}', 'New homes for you', ['These homes are new this week and fit what you look for.', 'Would you like to see one? Answer this email, and we find a time.']),
            new Campaign('near', 'win', 'trophy', 'Sold near you', 'The day after you sell in their suburb', 'Owners in the same suburb', 'Sold in {suburb}', 'Sold in {suburb}', ['We just sold a home near you, in {suburb}.', 'Do you wonder what this means for your own home? Answer this email, and we tell you what we see in your street. It costs nothing.']),
            new Campaign('price-update', 'stay', 'up', 'Would you like a price update?', 'Once a year', 'Everyone who bought more than a year ago', 'What is happening in {suburb}, {first}', 'A price update?', ['You have been in your home for a while, and {suburb} did not stand still.', 'Would you like to know what homes like yours sell for now? Answer with "yes", and we send you an update. It costs nothing.']),
            new Campaign('quiet', 'stay', 'mail', 'We have not spoken for a while', '6 months without a contact', 'Everyone with a last contact', 'How are you, {first}?', 'How are you?', ['We have not spoken for a while, and wanted to say hello.', 'Is a move, a renovation or a question about your home on your mind? Just answer this email.']),
        ];

        return array_combine(array_map(fn (Campaign $one): string => $one->key, $all), $all);
    }
}
