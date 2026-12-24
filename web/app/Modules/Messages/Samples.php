<?php

declare(strict_types=1);

namespace App\Modules\Messages;

use App\Modules\Messages\Contracts\Letter;

/** One example of each kind of email. The people and homes in it do not exist. */
final class Samples
{
    /** @return array<string, array{string, string, Letter}> key => name, when it is sent, the email */
    public static function all(): array
    {
        $home = '12 Example Street, Geelong VIC 3220';
        $to = fn (string $path): string => url($path);

        return [
            'code' => ['Sign-in code', 'Each time someone signs in by email', new Letter('Your code is 482 913', 'Your sign-in code', 'Sam', ['Type this code on the page where you sign in. It works for 10 minutes.'], code: '482913', note: 'Did you not ask for this? Then you can ignore it. Never give this code to anyone.')],
            'lead' => ['New lead', 'At once, to the agent or business it is for', new Letter('New lead: Ben Taylor', 'Ben Taylor is waiting for you', 'Mia', [$home, '0400 000 000, ben@example.com', 'Wants: See it, Price guide', 'Is the shed included?'], button: 'Open the lead', link: $to('/leads'), note: 'Whoever answers first is often the one who gets the job.')],
            'answer' => ['Answer to a question', 'About a minute after the agent writes, to people without an account', new Letter("Mia Chen answered: {$home}", 'Mia Chen answered you', 'Ben', ['Yes, the shed stays with the home.', 'The next open home is on Saturday at 10 am. Would you like to come?'], button: 'Answer', link: $to('/'), note: 'Press the button to answer. The page is private: only people with this email can open it.')],
            'chat' => ['New message', 'After 10 minutes, when someone has not read it on the site', new Letter('Ben Taylor wrote to you', 'Ben Taylor wrote to you', 'Mia', [$home], button: 'Open', link: $to('/messages'), note: 'You choose what we email you, on the Alerts page.')],
            'visit' => ['Visit booked', 'At once, with an entry for the calendar', new Letter("Your visit: {$home}", 'Your visit is booked', 'Ben', ['Saturday 6 February, 10:00 to 10:30 am', $home, 'With Mia Chen at Bay Realty.'], button: 'Change or cancel', link: $to('/'), note: 'It is in this email for your calendar too.')],
            'saved' => ['New homes for a saved search', 'As often as the person chose', new Letter('2 new homes for you', '2 new homes for you', 'Ben', ['They fit your search: House in Geelong, 3 bedrooms, under $700,000.'], items: [['title' => '$640,000', 'text' => $home, 'link' => $to('/search')], ['title' => '$655,000 to $690,000', 'text' => '8 Example Avenue, Belmont VIC 3216', 'link' => $to('/search')]], button: 'See them all', link: $to('/search'), stop: $to('/'))],
            'bill' => ['Bill', 'After each payment', new Letter('Your bill from Social Real Estate', 'Thank you, it is paid', 'Olivia', ['Extended Sale package, $99.00', 'Tax invoice 1024, GST included $9.00'], button: 'See the bill', link: $to('/billing'))],
            'advert' => ['Advert approved', 'When SRE has read it', new Letter('Your advert is approved', 'Your advert is approved', 'Raj', ['Raj\'s Removals shows in 3220, beside the search, from 1 February to 28 February.'], button: 'See how it does', link: $to('/my-adverts'))],
        ];
    }
}
