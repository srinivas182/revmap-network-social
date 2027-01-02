<?php

declare(strict_types=1);

namespace App\Modules\Messages;

use App\Modules\Messages\Contracts\Letter;

/** Every email that the platform sends by itself, with an example. The people and homes in it do not exist. */
final class Library
{
    /** @var array<string, array<string, array{string, string, string, string, string, string|null}>> group => key => name, when it goes out, subject, title, first line, button */
    private const ALL = [
        'Signing in' => [
            'access.code' => ['Sign-in code', 'Each time someone signs in by email', '482913 is your sign-in code', 'Your sign-in code', 'Enter this code to sign in. It works once, for 10 minutes.', null],
            'access.join' => ['Code to join', 'When someone joins', '482913 is your code to join', 'Welcome to Social Real Estate', 'Enter this code to finish joining. It works once, for 10 minutes.', null],
            'access.confirm' => ['Code for a change', 'When someone changes how they sign in', '482913 is your code', 'Confirm it is you', 'Enter this code to change your sign-in details.', null],
            'access.known' => ['Already a member', 'When a member joins again', 'You already have an account', 'Welcome back', 'This email already has a Social Real Estate account.', 'Sign in'],
            'access.no-account' => ['No account yet', 'When someone signs in with an unknown email', 'Join Social Real Estate', 'You do not have an account yet', 'You can join in about a minute.', 'Join now'],
            'access.new-device' => ['New sign-in', 'When a new device signs in', 'New sign-in to your account', 'New sign-in', 'Someone signed in with Safari on an iPhone.', 'This was not me'],
            'access.was-this-you' => ['Was this you?', 'When a sign-in looks strange', 'Was this you?', 'Was this you?', 'Someone signed in to your account with Chrome on Windows.', 'Tell us'],
            'access.changed' => ['Sign-in changed', 'When a password or phone changes', 'Your sign-in has changed', 'Your sign-in has changed', 'Your password was changed.', 'Open Security'],
            'access.locked' => ['Account locked', 'After "No, not me"', 'We locked your account to keep it safe', 'Your account is locked', 'Sign in with a code to open it again.', 'Sign in'],
            'access.stopped' => ['Someone was stopped', 'After many wrong codes', 'We stopped someone at your account', 'We stopped someone at your account', 'They did not get in.', 'Open Security'],
            'access.backup-code' => ['Backup code used', 'When a backup code is used', 'A backup code was used', 'A backup code was used', 'You have 6 left.', 'Open Security'],
            'access.closed' => ['Account closed', 'When someone closes their account', 'Your account is closed', 'Your account is closed', 'We remove your details in 30 days.', 'Sign in'],
        ],
        'Leads and messages' => [
            'leads.new' => ['New lead', 'At once, to the agent', 'New lead: Ben Taylor', 'Ben Taylor is waiting for you', '12 Example Street, Geelong VIC 3220', 'Open the lead'],
            'leads.sent' => ['We sent your question', 'To the person who asked', 'We sent your details to Mia Chen', 'Your question is on its way', 'We sent it to Mia Chen, and to nobody else.', null],
            'leads.late' => ['Leads that wait', 'When nobody answered in time', '3 people are still waiting for your answer', '3 people are waiting', 'Ben Taylor, Ana Bell, Tom Reed.', 'See who is waiting'],
            'leads.given' => ['A lead for you', 'When a colleague gives a lead', 'Olivia gave you a lead: Ben Taylor', 'Ben Taylor is yours now', '12 Example Street, Geelong VIC 3220', 'Open the lead'],
            'referrals.offered' => ['A referred person for you', 'When SRE offers a seller or investor to an agent', 'SRE has a seller for you in Torquay', 'SRE has a seller for you in Torquay', 'Somebody in Torquay wants to talk to an agent, and SRE thought of you.', 'Look and decide'],
            'subscriptions.news' => ['Subscription', 'Before the free days end, when a card did not work, and when it ends', 'Your free days end on Friday 29 January', 'Your free days end on Friday 29 January', 'Choose monthly or yearly now. You keep the free days that are left.', 'My subscription'],
            'papers.sent' => ['Documents of a home', 'When somebody asks for them', 'Documents of 12 Example Street', 'The home and its documents are in your Saved section', 'We added 12 Example Street, Geelong VIC 3220 to your Saved section. These documents are there for you to read.', 'Open the folder'],
            'referrals.billed' => ['Who has the invoice for a lead', 'When the home is sold or let', 'The invoice for your lead went to Sample Coast Realty', 'The invoice for your lead went to Sample Coast Realty', 'Your agency pays it in 14 days. You pay nothing yourself.', 'Open my leads'],
            'referrals.news' => ['News about somebody you referred', 'At each step', 'Grace Ward has an agent now', 'Grace Ward has an agent now', 'Noah Reid from Sample Coast Realty talks to them now.', 'Open my list'],
            'leads.reminder' => ['Reminder about a lead', 'At the time the agent chose', 'Reminder: Ben Taylor', 'Talk to Ben Taylor', '12 Example Street, Geelong VIC 3220', 'Open the lead'],
            'regions.open' => ['We are open where you are', 'Once, when a region opens', 'We are open in Ballarat', 'We are open in Ballarat', 'You asked us to tell you. Today is the day.', 'See the homes'],
            'feeds.caution' => ['Something looks strange in your CRM', 'When a CRM changes many homes at once, or the FTP login is used from a new place', 'Your CRM wants to change many homes at once', 'Is this right?', 'We wait until you say that it is right. Your homes stay as they are.', 'Open my CRM'],
            'campaigns.friend' => ['May we send you news?', 'When a seller or buyer asks a friend', 'Mia Chen would like to tell you about the sale of a home', 'May we send you news?', 'If you do nothing, you hear nothing more.', 'Yes, tell me'],
            'referrals.invite' => ['An agent is recommended', 'When a member sends a seller to an agent who is not here yet', 'You are recommended as an agent', 'You are recommended as an agent', 'Mia knows somebody who wants to sell a home, and thought of you.', 'Join as an agent'],
            'leads.own' => ['An email an agent wrote', 'When an agent writes to a lead', 'About 12 Example Street', 'About 12 Example Street', 'The shed stays with the home.', null],
            'inbox.answer' => ['Answer to a question', 'To people without an account', 'Mia Chen answered: 12 Example Street', 'Mia Chen answered you', 'Yes, the shed stays with the home.', 'Answer'],
            'inbox.help' => ['Help request', 'To the help desk of SRE', 'Help request 24: I cannot sign in', 'I cannot sign in', 'Ben Taylor asks about: My account.', 'Open it'],
            'alerts.one' => ['One alert', 'For news that has no email of its own', 'Ben Taylor wrote to you', 'Ben Taylor wrote to you', '12 Example Street, Geelong VIC 3220', 'Open'],
            'alerts.many' => ['Alerts of the night', 'In the morning, after quiet hours', '4 things for you', '4 things for you', 'This came while you were away.', 'See them all'],
            'calls.booked' => ['Call booked', 'When a visitor books a call', 'Your call with Mia Chen', 'Your call is booked', 'Tuesday 2 February, 10:00 am.', 'See or cancel'],
        ],
        'Visits, offers and rentals' => [
            'visits.booked' => ['Visit booked', 'To the visitor, also for changes', 'Your visit: 12 Example Street', 'Your visit is booked', 'Saturday 6 February, 10:00 to 10:30 am', 'Change or cancel'],
            'visits.agent' => ['Visit news', 'To the agent', 'Ben Taylor booked a visit', 'Ben Taylor booked a visit', 'Saturday 6 February, 10:00 am', 'Open the visit'],
            'visits.after' => ['Thank you after a visit', 'After the agent presses Send', 'Thank you for coming', 'Thank you for coming', 'It was good to meet you.', 'Tell us what you think'],
            'visits.here' => ['Checked in at the door', 'To the visitor, at an open home', 'You are checked in: 12 Example Street', 'Thank you for coming', 'Price: $800,000', 'Photos, floor plan and my answer'],
            'visits.week' => ['News about a visited home', 'Once a week, until they stop it', 'Still open: 12 Example Street', 'The home you visited', 'It is still for sale.', 'See the home'],
            'visits.thank' => ['Thank your visitors', 'To the agent, after an open home', 'Thank 6 visitors today', '6 visitors to thank', 'The words are ready.', 'Send the thank-you'],
            'offers.news' => ['News about an offer', 'To seller and buyers', 'A new offer for your home', 'A new offer', '12 Example Street, Geelong VIC 3220', 'Open it'],
            'rentals.news' => ['News about an application', 'To the renter', 'Your application is being read', 'Your application is being read', '8 Example Avenue, Belmont VIC 3216', 'See my applications'],
            'rentals.reference' => ['Reference for a renter', 'To the person they named', 'Ana Bell gave your name', 'Three quick questions', 'It takes less than a minute.', 'Answer'],
        ],
        'Homes and sellers' => [
            'search.new' => ['New homes for a saved search', 'As often as the person chose', '2 new homes for you: Geelong', '2 new homes for you', 'For your search: House in Geelong.', 'See them all'],
            'early.invite' => ['Early look at a home', 'When an agent invites a buyer', 'Mia Chen shows you a home first', 'See it before everyone else', 'Mia Chen invites you to see a home.', 'See the home'],
            'early.friend' => ['A member shows a home', 'When an Early Access member invites somebody', 'Jack Moore wants to show you a home', 'See it before everyone else', 'Jack Moore is an Early Access member and invites you to see one home.', 'See the home'],
            'sellers.invite' => ['Follow your sale', 'When an agent invites the seller', 'Follow the sale of 12 Example Street', 'Follow your home, live', 'You see how many people look, ask and visit.', 'Follow my home'],
            'records.take' => ['Property Card for an owner', 'When an agent started the card of a home at an appraisal', 'The Property Card of 5 Example Street, Lara', 'Your home, room by room', 'Noah Reid started a Property Card for your home. With your yes it is yours alone.', 'See my Property Card'],
            'stays.trips' => ['A trip to a stay', 'To the guest and the owner, when one of them answers, pays or cancels, and on the day before', 'You are booked', 'You are booked', 'Quiet garden home near the surf, Fri 15 Jan to Mon 18 Jan.', 'Open my trip'],
            'stays.question' => ['A question about a stay', 'To the owner, when somebody asks on the page, and once more after a day', 'Mia asks about Quiet garden home', 'Mia asks about Quiet garden home', 'How far is it to the beach?', 'Answer'],
            'stays.answer' => ['The owner answered a question', 'To the person who asked', 'Emily answered: Quiet garden home', 'Emily answered you', 'Five minutes on foot, along the river.', 'See the stay'],
            'stays.news' => ['News about a stay', 'To the owner of a holiday home', 'Your stay is on the site', 'Your stay is on the site', 'Quiet garden home near the surf is live. Guests can find it now.', 'Open my stay'],
            'search.folder' => ['Invited to a folder', 'When someone shares saved homes', 'Mia shares homes with you', 'Mia shares homes with you', 'Mia Chen shares the folder “Near Mum” with you.', 'Open the folder'],
            'sellers.week' => ['Your home this week', 'Once a week, to the seller', 'Your home this week: 84 people looked', 'Your home this week', '84 people looked at the page.', 'See everything'],
            'sellers.news' => ['News about your sale', 'To seller or agent', 'Mia Chen sent you a question', 'Mia Chen sent you a question', '12 Example Street, Geelong VIC 3220', 'Open'],
            'boosts.results' => ['Results of a boost', 'When a boost ends', 'Your boost has ended', 'Your results', '42 more people saw your home.', 'See each day'],
            'clients.page' => ['Your home search', 'When a buyers agent starts', 'Zoe Page looks for a home for you', 'Your home search', 'Zoe Page made a page for you.', 'Open your page'],
            'clients.agreement' => ['Agreement to read', 'When a buyers agent sends one', 'Zoe Page sent you an agreement', 'Read it before you say yes', 'Take your time.', 'Read it'],
            'feeds.steps' => ['Steps for a CRM', 'To the person who connects it', 'Connect Bay Realty to Social Real Estate', 'Connect Eagle', 'Bay Realty asked us to send you these steps.', null],
            'feeds.crm-ready' => ['Your CRM is ready', 'When a CRM can be connected', 'You can connect Rex now', 'Rex is ready', 'You asked us to tell you.', 'Connect now'],
            'feeds.watch' => ['CRM feeds need a look', 'To HQ', 'CRM feeds need a look', 'CRM feeds have changed', 'Bay Realty: no file for 2 days.', 'Open CRM feeds'],
            'feeds.soldly-ended' => ['Soldly has ended', 'When the connection ends', 'Please connect Soldly again', 'Your Soldly connection has ended', 'Your homes here stay as they are.', 'Connect again'],
            'feeds.soldly-quiet' => ['Soldly is quiet', 'When Soldly does not answer', 'We cannot reach Soldly', 'We cannot reach Soldly', 'We keep trying.', 'See my connection'],
        ],
        'People, groups and tasks' => [
            'people.approved' => ['Approved', 'When SRE says yes', 'You are approved as Agent', 'You are approved', 'Everything is open for you now.', 'Open your dashboard'],
            'people.more' => ['One more thing', 'When SRE needs more', 'We need one more thing', 'Almost there', 'Please add your licence.', 'Add it now'],
            'people.refused' => ['Not approved', 'When SRE says no', 'About your Agent role', 'We could not approve this role', 'You can correct the details and send them again.', 'See your details'],
            'people.licence-ends' => ['Licence ends soon', '30 and 7 days before', 'Your licence ends in 30 days', 'Time to renew your licence', 'Send the new one when you have it.', 'Send the new licence'],
            'people.paused' => ['Role paused', 'When a licence ended', 'Your role is paused', 'Your licence has ended', 'Nothing is deleted.', 'Send the new licence'],
            'people.invite' => ['Join a team', 'When an agency invites someone', 'Olivia Hart invited you to Bay Realty', 'Join Bay Realty', 'It takes about a minute.', 'Join the team'],
            'people.left' => ['Someone left', 'To the owner of the agency', 'Tom Reed left your agency', 'Tom Reed left', 'Their homes and open leads are yours now.', 'See your team'],
            'people.leaves' => ['Someone will leave', 'To the owner of the agency', 'Tom Reed leaves on 1 March', 'Tom Reed leaves on 1 March', 'Choose who takes over.', 'Choose who takes over'],
            'people.heir' => ['Homes for you', 'To the person who takes over', 'You look after 4 more homes', 'You look after 4 more homes', 'They were with Tom Reed.', 'See your homes'],
            'people.staff' => ['Welcome to HQ', 'When someone joins the SRE team', 'You can now use SRE Admin', 'Welcome to the SRE team', 'Sign in with this email.', 'Sign in'],
            'groups.invite' => ['Look after a group', 'When a second manager is asked', 'Help look after Surf Club', 'Help look after Surf Club', 'Two managers must agree.', 'Say yes'],
            'groups.yes' => ['We need your yes', 'When another manager asks', 'Pay $400 to the bank', 'We need your yes', 'Nothing happens until another manager agrees.', 'Look at it'],
            'groups.page' => ['Your group page', 'When SRE read the page', 'The page of Surf Club is live', 'Your page is live', 'Share it with your members.', 'Open your group'],
            'groups.gift' => ['Your home did some good', 'To the seller, after a gift', 'Your home helped Surf Club', 'Your home did some good', 'SRE gave $250 to Surf Club.', 'See their page'],
            'tasks.given' => ['A task for you', 'When someone gives you a task', 'Olivia gave you a task: Call the seller', 'Call the seller', 'Please do it by Friday.', 'Open the task'],
            'tasks.morning' => ['Your tasks today', 'At 7:30 in the morning', 'Your tasks: 2 for today', 'Good morning', 'You have 2 for today.', 'Open my tasks'],
            'ideas.step' => ['News about your idea', 'When an idea moves on', 'We plan your idea', 'We plan your idea', 'It is on our list now.', 'See my ideas'],
            'ideas.joined' => ['Others told us the same', 'When ideas are joined', 'Others told us the same', 'You are not the only one', 'It counts for more now.', 'See my ideas'],
            'reviews.ask' => ['How was your agent?', 'After a sale or rental, and one reminder', 'How was Mia Chen?', 'How was Mia Chen?', 'It takes one minute.', 'Write a review'],
            'reviews.new' => ['New review', 'To the agent, at once', 'Bella B. gave you 5 stars', 'Bella B. gave you 5 stars', 'She kept us informed every week.', 'Answer it'],
            'ideas.live' => ['Your idea is live', 'When it is built', 'Your idea is live', 'Your idea is live', 'Thank you for telling us.', 'See your thank-you'],
            'ideas.summary' => ['Best ideas', 'To HQ', '5 ideas to look at', '5 ideas to look at', 'The best ones are first.', 'Make the work pack'],
            'pilot.start' => ['In the pilot', 'To everyone in an agency that joins the pilot', 'Your agency is in the SRE pilot', 'You are one of the first', 'You see parts of SRE before others do.', 'Open the pilot page'],
            'launch.moved' => ['We have moved', 'Once, to members of the old site', 'Your account at the new Social Real Estate', 'We have moved to a new website', 'Your account came with us.', 'Sign in'],
        ],
        'Money and adverts' => [
            'billing.bill' => ['Bill', 'After each payment', 'Your bill from Social Real Estate', 'Thank you, it is paid', 'Extended Sale package, $99.00', 'See the bill'],
            'billing.coming' => ['Payment soon', 'Before a monthly payment', 'We take $240.00 on 1 March', 'We take $240.00 on 1 March', 'For homes of this month.', 'See my bills'],
            'billing.package' => ['Package of a home', 'When a package ends soon, has ended, or is used by a new agent', 'Your package ends in 30 days', 'Your package ends in 30 days', 'Until then you can list your home again, also with another agent, at no new cost.', 'See my home'],
            'billing.no-refund' => ['No refund', 'When HQ refuses a refund', 'About your refund for 1024', 'We cannot give this refund', 'The campaign had started.', 'See the invoice'],
            'money.reward' => ['Reward', 'When a reward is ready or cancelled', 'You earned $20', 'You earned $20', 'From a home you shared.', 'See my rewards'],
            'rewards.gift' => ['A gift from a sale', 'To the seller, when nobody earned the bonus for sharing', 'Choose who gets a gift from your sale', 'Choose who gets a gift from your sale', 'You choose a community group. The gift is from you and from us, together.', 'Choose a group'],
            'money.statement' => ['Statement', 'Each month, to members who earn', 'Your statement for January', 'Your statement for January', 'You earned $64.', 'See the statement'],
            'money.payout' => ['Money to your bank', 'When a payout moves', '$120 is on its way', '$120 is on its way', 'It takes one or two days.', 'See my payouts'],
            'money.bank' => ['Bank account changed', 'At once, for safety', 'Your bank account was changed', 'Your bank account was changed', 'Was this not you? Tell us now.', 'See your details'],
            'money.details' => ['Your tax details', 'When SRE checked them', 'Your details are right', 'Your details are right', 'You can move your money to your bank now.', 'Move money'],
            'adverts.news' => ['News about an advert', 'When SRE read it, or it ends soon', 'Your advert is approved', 'Your advert is approved', 'It shows in 3220 from 1 February.', 'See how it does'],
        ],
    ];

    /** @return array<string, array{group: string, name: string, when: string, subject: string}> */
    public static function all(): array
    {
        $found = [];

        foreach (self::ALL as $group => $letters) {
            foreach ($letters as $key => [$name, $when, $subject]) {
                $found[$key] = ['group' => $group, 'name' => $name, 'when' => $when, 'subject' => $subject];
            }
        }

        return $found;
    }

    public static function example(string $key): ?Letter
    {
        foreach (self::ALL as $letters) {
            if (isset($letters[$key])) {
                [, , $subject, $title, $line, $button] = $letters[$key];
                $isCode = in_array($key, ['access.code', 'access.join', 'access.confirm'], true);
                $homes = $key === 'search.new' ? [['title' => '$640,000', 'text' => '12 Example Street, Geelong VIC 3220', 'link' => url('/search')], ['title' => '$655,000 to $690,000', 'text' => '8 Example Avenue, Belmont VIC 3216', 'link' => url('/search')]] : [];

                return new Letter($subject, $title, 'Sam', [$line], code: $isCode ? '482913' : null, button: $button, link: $button === null ? null : url('/'), note: $isCode ? 'If you did not ask for this, you can ignore it. Never give this code to anyone.' : null, items: $homes, key: $key);
            }
        }

        return null;
    }
}
