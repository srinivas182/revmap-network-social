<?php

declare(strict_types=1);

namespace App\Modules\Integrations;

use App\Platform\Support\ServiceTokens;

/** The guide of each service in the catalogue. Checked with the help pages of the services in December 2026. */
final class Guides
{
    /** What Stripe must tell us. NewsController reads exactly these. */
    public const STRIPE_NEWS = [
        'checkout.session.completed', 'checkout.session.expired', 'checkout.session.async_payment_succeeded', 'checkout.session.async_payment_failed',
        'payment_intent.succeeded', 'payment_intent.payment_failed', 'refund.updated', 'refund.failed', 'charge.dispute.created', 'charge.dispute.closed', 'mandate.updated',
    ];

    private const REFUSED = 'The service refused these details';

    public static function for(string $key): ?Guide
    {
        $site = (string) preg_replace('#^https?://#', '', url('/'));

        return match ($key) {
            'stripe' => new Guide(
                'Paying for packages, adverts and AI credits.', 15, 'No monthly fee. Stripe takes a part of each payment.',
                [
                    new Step('Sign in to Stripe. To test, stay in a sandbox (test mode): the page says so at the top. No real money moves there.', ['Open Stripe', 'https://dashboard.stripe.com/']),
                    new Step('Open the API keys. Copy the publishable key and the secret key into the boxes on this page.', ['Open API keys', 'https://dashboard.stripe.com/apikeys']),
                    new Step('Open Webhooks and press Create new destination. Leave the API version as it is, and choose Events on your account.', ['Open Webhooks', 'https://dashboard.stripe.com/webhooks']),
                    new Step('Choose these events, then press Continue. Search for each one by its name.', copy: [['label' => 'All events', 'value' => implode("\n", self::STRIPE_NEWS)]]),
                    new Step('Choose Webhook, paste this address as the Endpoint URL, and press Create destination.', copy: [['label' => 'Endpoint URL', 'value' => url('/stripe/news')]]),
                    new Step('On the page of the new destination, reveal the signing secret. It starts with whsec_. Copy it into the third box here.'),
                    new Step('Press Save, then Test, then switch it on.'),
                ],
                ['A Stripe account of the business that sells', 'The ABN and the bank account of the business, before real payments'],
                [
                    ['words' => 'Fill in the business name and the ABN under Settings on this page. Without them nobody can buy.'],
                    ['words' => 'Check that each package has a price and is on.', 'href' => '/admin/packages', 'label' => 'Open packages'],
                    ['words' => 'Buy something as an agent. In test mode use card 4242 4242 4242 4242, any later date and any three numbers. The invoice must say Paid.'],
                ],
                [
                    ['problem' => 'Someone paid, and the invoice still waits', 'do' => 'Stripe cannot reach us. In Stripe open Webhooks, your destination, then Event deliveries. A failed one shows why. Check the address and the signing secret, then send it again there.'],
                    ['problem' => 'Buying says "opens soon"', 'do' => 'Stripe is off, or the business name or the ABN is missing in the settings.'],
                    ['problem' => self::REFUSED, 'do' => 'All three must come from the same place: all from test mode, or all from live mode.'],
                ],
                'For real payments, switch Stripe to live mode and do every step again there: live mode has other keys, and its own webhook with its own signing secret.',
                3, true, ['billing.seller-name', 'billing.seller-abn', 'billing.seller-address', 'billing.seller-email', 'billing.gst', 'billing.payto', 'billing.debit'],
            ),
            'brevo' => new Guide(
                'Every email: codes, alerts, visits and receipts.', 15, 'A free plan has a daily limit. Paid plans have none.',
                [
                    new Step('Sign in to Brevo. In Settings, open Senders and domains, and add the domain that sends the emails.', ['Open senders and domains', 'https://app.brevo.com/senders/domain/list'], [['label' => 'Domain', 'value' => 'socialrealestate.ai']]),
                    new Step('Brevo shows some DNS records. Add them where the domain is managed, such as Cloudflare. Then press Authenticate in Brevo. Without them, emails land in spam.'),
                    new Step('Add the sender address and confirm it.', ['Open senders', 'https://app.brevo.com/senders/list']),
                    new Step('Allow our server, so Brevo does not block it. Open Authorized IPs, press Authorize IP addresses and paste this. Brevo then refuses every address that is not on the list, so add your other systems too.', ['Open Authorized IPs', 'https://app.brevo.com/security/authorised_ips'], self::address()),
                    new Step('Open SMTP and API, then API keys. Make a key and copy it into the box here. Brevo shows it only once.', ['Open API keys', 'https://app.brevo.com/settings/keys/api'], [['label' => 'Name of the key', 'value' => 'Social Real Estate']]),
                    new Step('Press Save, then Test, then switch it on.'),
                ],
                ['Access to the DNS of the domain'],
                [
                    ['words' => 'Check the sender name and the sender email under Settings on this page. The email must be the one from step 3.'],
                    ['words' => 'Send yourself an example, and look at it on a phone too.', 'href' => '/admin/emails', 'label' => 'Open emails'],
                ],
                [
                    ['problem' => self::REFUSED, 'do' => 'Copy an API key that starts with xkeysib-, not an SMTP key. When the key is right, the address of our server is missing in Authorized IPs. Brevo sends you an email about that.'],
                    ['problem' => 'The test passes, and no email comes', 'do' => 'The sender in our settings is not a confirmed sender in Brevo. In Brevo, open Transactional, then Logs: it says why.'],
                    ['problem' => 'Emails land in spam', 'do' => 'One of the DNS records is missing. In Brevo the domain must say Authenticated.'],
                ],
                first: 2, settings: ['messages.company', 'messages.sender-email', 'messages.support-email', 'messages.address', 'inbox.reply-domain'],
            ),
            'openai' => new Guide(
                'The microphone in Ask SRE. People speak, and read their words before they send them. Without it, they type.', 8, 'You pay for each minute of speech, less than one US cent. Our settings hide the microphone at a sum each month.',
                [
                    new Step('Sign in to the OpenAI Platform with the account of the business. This is not ChatGPT.', ['Open the platform', 'https://platform.openai.com/']),
                    new Step('Add a payment method and buy the first credits.', ['Open billing', 'https://platform.openai.com/settings/organization/billing/overview']),
                    new Step('Make a project for this platform, and set the most it may cost each month under Limits.', ['Open projects', 'https://platform.openai.com/settings/organization/projects'], [['label' => 'Name of the project', 'value' => 'Social Real Estate']]),
                    new Step('Open API keys, choose that project and press Create new secret key. Copy the key into the box here. It shows only once.', ['Open API keys', 'https://platform.openai.com/api-keys'], [['label' => 'Name of the key', 'value' => $site]]),
                    new Step('Press Save, then Test, then switch it on.'),
                    new Step('The privacy policy must say that OpenAI turns speech into words, also outside Australia. Ask the lawyer. Then open "Speak to Ask SRE" under Modules and switches.'),
                ],
                ['A card of the business', 'The words for the privacy policy'],
                [
                    ['words' => 'Open the round Ask SRE button on a phone and press the microphone. Say: what tasks are due today? The words stand in the box.'],
                ],
                [
                    ['problem' => 'There is no microphone', 'do' => 'The switch "Speak to Ask SRE" is off, the monthly limit is reached, or the browser is very old.'],
                    ['problem' => self::REFUSED, 'do' => 'Make a new key in the project. With an Australian project, also switch on "use the Australian address" below.'],
                ],
                settings: ['assistant.voice-model', 'assistant.voice-limit', 'assistant.voice-price', 'assistant.voice-australia'],
            ),
            'anthropic' => new Guide(
                'AI answers of Ask SRE, Draft with AI, Improve with AI and My helper. Without it, Ask SRE uses ready answers.', 10, 'You pay for what is used. Our settings stop free AI help at a sum each month.',
                [
                    new Step('Sign in to the Claude Console with the account of the business. This is not the Claude chat app.', ['Open the Console', 'https://platform.claude.com/']),
                    new Step('Add a payment method and buy the first credits. Without credits every answer fails.', ['Open billing', 'https://platform.claude.com/settings/billing']),
                    new Step('Make a workspace for this platform. In it, open Spend limits and set the most it may cost each month.', ['Open workspaces', 'https://platform.claude.com/settings/workspaces'], [['label' => 'Name of the workspace', 'value' => 'Social Real Estate']]),
                    new Step('Open API keys, choose that workspace and press Create key. Copy the key into the box here. It shows only once.', ['Open API keys', 'https://platform.claude.com/settings/keys'], [['label' => 'Name of the key', 'value' => $site]]),
                    new Step('Press Save, then Test, then switch it on.'),
                ],
                ['A card of the business'],
                [
                    ['words' => 'Nothing to choose: a newer model is tested and used by itself. The free credits and the monthly limit are under Settings on this page.'],
                    ['words' => 'Press the round Ask SRE button and ask something general, such as "How do I get my home ready to sell?" Then, as an agent, press Draft with AI on a home.'],
                    ['words' => 'See what AI costs, and who used it.', 'href' => '/admin/ai', 'label' => 'Open AI and credits'],
                ],
                [
                    ['problem' => 'The test passes, and the answers have no AI', 'do' => 'The account has no credits, the monthly limit is reached, or the model name in our settings is not right. The Console shows the exact names.'],
                    ['problem' => self::REFUSED, 'do' => 'Make a new key. It starts with sk-ant-api. A key that starts with sk-ant-admin does not work here.'],
                ],
                first: 4, settings: ['assistant.follow-model', 'assistant.model', 'assistant.month-limit', 'assistant.free-daily', 'assistant.price-in', 'assistant.price-out'],
            ),
            'meta-posts' => new Guide(
                'Members connect their Facebook Page and Instagram once. Then a post goes out without opening them. Personal profiles are not possible: Facebook allows only Pages.', 45, 'Free. Meta looks at the app first, and that takes days or weeks.',
                [
                    new Step('Sign in to Meta for Developers with the business account. Press Create app and choose to manage everything on a Page. Use another app than the one for signing in, so a no from Meta never stops the sign-in.', ['Open my apps', 'https://developers.facebook.com/apps/']),
                    new Step('Add Instagram to the app, with the way that uses Facebook Login.'),
                    new Step('In Facebook Login, open Settings and paste this under Valid OAuth Redirect URIs.', copy: [['label' => 'Address', 'value' => url('/social/back/meta')]]),
                    new Step('Ask for advanced access to these permissions, and to no others.', copy: [['label' => 'Permissions', 'value' => "pages_show_list\npages_read_engagement\npages_manage_posts\ninstagram_basic\ninstagram_content_publish"]]),
                    new Step('Copy the App ID and the App secret into the boxes here. Press Save, then Test, then switch it on.'),
                    new Step('Open "Social accounts" for the team only. Connect your own Page, post one home, and film the screen: Meta asks for that film.'),
                    new Step('Send the app for review, with business verification. After the yes, open "Social accounts" for everyone.'),
                ],
                ['A verified Meta business account', 'The privacy policy, which must name Facebook and Instagram', 'A Page and an Instagram business account to try it'],
                [['words' => 'Open a home under Share and earn. Choose your Page under Post now. First open "Social accounts" for the team.', 'href' => '/admin/modules', 'label' => 'Open switches']],
                [['problem' => 'Only people of our team can connect', 'do' => 'Meta did not say yes yet, or the app is not live.'], ['problem' => 'Instagram is missing', 'do' => 'It must be a business or creator account, and linked to the Page in the settings of the Page.']],
                settings: ['social.day'],
            ),
            'linkedin-posts' => new Guide(
                'Members connect their own LinkedIn profile, and a post goes out without opening it. They connect again every 60 days.', 15, 'Free.',
                [
                    new Step('Sign in to LinkedIn Developers and open the app for signing in, or make one. It must belong to the LinkedIn page of the business.', ['Open LinkedIn apps', 'https://www.linkedin.com/developers/apps']),
                    new Step('In Products, add Share on LinkedIn, and Sign In with LinkedIn using OpenID Connect. Both come at once.'),
                    new Step('In Auth, paste this under Authorized redirect URLs. Copy the client ID and the primary client secret into the boxes here.', copy: [['label' => 'Address', 'value' => url('/social/back/linkedin')]]),
                    new Step('Press Save, then Test, then switch it on.'),
                ],
                ['The LinkedIn page of the business'],
                [['words' => 'Open "Social accounts" for the team. Connect your own profile and post one home.', 'href' => '/admin/modules', 'label' => 'Open switches']],
                [['problem' => 'LinkedIn does not take any post', 'do' => 'LinkedIn closes an old version of its door each year. Tell the developers: the version stands in LinkedIn.php.']],
                settings: ['social.day'],
            ),
            'google-analytics' => new Guide(
                'Which pages people open, and where they come from. Our own reports work without it.', 10, 'Free.',
                [
                    new Step('Sign in to Google Analytics with the account of the business. Make an account and a property for this website.', ['Open Google Analytics', 'https://analytics.google.com/'], [['label' => 'Website', 'value' => url('/')]]),
                    new Step('In Admin, open Data streams, choose Web and enter our address. Copy the Measurement ID. It starts with G-.'),
                    new Step('On the same page switch Enhanced measurement off. We send the pages ourselves, without names, emails or search words.'),
                    new Step('Press Save, then Test, then switch it on.'),
                    new Step('Ask the lawyer about the cookie words and the privacy policy. Then fill in "Who approved the cookie words", and switch on "Visitor numbers with Google and Meta" under Modules and switches.'),
                ],
                ['A Google account of the business', 'A privacy policy that names Google'],
                [['words' => 'Open the website in a private window and press Allow. In Google Analytics, open Realtime. You see one visitor.']],
                [['problem' => 'No visitor shows', 'do' => 'Many browsers and ad blockers stop it, and only people who press Allow are counted. So the numbers are always lower than ours.']],
                settings: ['measure.advice'],
            ),
            'meta-pixel' => new Guide(
                'Which Facebook and Instagram adverts bring people who ask about a home.', 10, 'Free.',
                [
                    new Step('Sign in to Meta Events Manager with the business account. Press Connect data, choose Web, and make a pixel.', ['Open Events Manager', 'https://business.facebook.com/events_manager2']),
                    new Step('Copy the ID of the pixel, about 15 numbers, into the box here. Do not add any code: it is built in.'),
                    new Step('In the settings of the pixel, switch Automatic advanced matching off. We never send names, emails or phone numbers.'),
                    new Step('Press Save, then Test, then switch it on.'),
                    new Step('Ask the lawyer about the cookie words and the privacy policy. Then fill in "Who approved the cookie words", and switch on "Visitor numbers with Google and Meta" under Modules and switches.'),
                ],
                ['A Meta business account', 'A privacy policy that names Meta'],
                [['words' => 'Open the website in a private window and press Allow. In Events Manager, open Test events. You see PageView.']],
                [['problem' => 'Nothing shows', 'do' => 'Look without an ad blocker, and press Allow first.']],
                settings: ['measure.advice'],
            ),
            'openstreetmap' => new Guide(
                'The map in search and on each home.', 1, 'Free.',
                [new Step('There is nothing to enter. Press Add OpenStreetMap, then Test, then switch it on.')],
                after: [['words' => 'Open the search and press Map.', 'href' => '/search', 'label' => 'Open the search']],
                trouble: [['problem' => 'The map is grey', 'do' => 'The free service is down for a moment. Nobody promises that it is always up. For a busy launch use MapTiler or Google Maps.']],
                first: 1,
            ),
            'google-maps' => new Guide(
                'The map in search and on each home, as people know it from Google.', 20, 'Free up to an amount each month, then Google charges for the views.',
                [
                    new Step('Sign in to Google Cloud, make a project and add a billing account.', ['Open Google Cloud', 'https://console.cloud.google.com/projectcreate']),
                    new Step('Turn on the Map Tiles API for that project.', ['Open the Map Tiles API', 'https://console.cloud.google.com/apis/library/tile.googleapis.com']),
                    new Step('Open Credentials, press Create credentials, then API key.', ['Open credentials', 'https://console.cloud.google.com/google/maps-apis/credentials']),
                    new Step('Restrict the key. Under Websites add our address. Under API restrictions choose only the Map Tiles API. Visitors can see this key, so this step protects your money.', copy: [['label' => 'Website', 'value' => url('/').'/*']]),
                    new Step('Open Quotas and set a daily limit, so a mistake can never become a large bill.', ['Open quotas', 'https://console.cloud.google.com/google/maps-apis/quotas']),
                    new Step('Copy the key into the box here. Press Save, then Test, then switch it on. The other maps switch off by themselves.'),
                ],
                ['A card of the business'],
                [['words' => 'Open the search and press Map.', 'href' => '/search', 'label' => 'Open the search']],
                [['problem' => self::REFUSED, 'do' => 'The Map Tiles API is not on, billing is missing, or our address is not in the list of websites. A change at Google can take five minutes.']],
            ),
            'maptiler' => new Guide(
                'The map in search and on each home, with a paid promise of service.', 10, 'A free plan to try. A business needs a paid plan.',
                [
                    new Step('Sign in to MapTiler and open Keys.', ['Open keys', 'https://cloud.maptiler.com/account/keys/']),
                    new Step('Make a key and allow only our address, because visitors can see the key.', copy: [['label' => 'Allowed website', 'value' => (string) parse_url(url('/'), PHP_URL_HOST)]]),
                    new Step('Open Maps, choose a style and copy its name from the address of the page.', ['Open maps', 'https://cloud.maptiler.com/maps/'], [['label' => 'A style that fits', 'value' => 'streets-v2']]),
                    new Step('Copy both into the boxes here. Press Save, then Test, then switch it on. The other maps switch off by themselves.'),
                ],
                after: [['words' => 'Open the search and press Map.', 'href' => '/search', 'label' => 'Open the search']],
                trouble: [['problem' => self::REFUSED, 'do' => 'Our address is not in the list of allowed websites, or the name of the style is not right.']],
            ),
            'other-map' => new Guide(
                'A map from any provider that gives a MapLibre style.', 5, 'Ask the provider.',
                [new Step('Ask your map provider for the style address. It starts with https:// and ends in style.json.'), new Step('If they ask which website may use it, give this.', copy: [['label' => 'Website', 'value' => url('/')]]), new Step('Paste the style address here. Press Save, then Test, then switch it on.')],
                trouble: [['problem' => 'This address does not give a map style', 'do' => 'It must be the address of the style, not of a page with a map.']],
            ),
            'twilio' => new Guide(
                'Text messages: codes, visit reminders and alerts.', 30, 'Each text costs money, and more in Australia than in the US.',
                [
                    new Step('Sign in to the Twilio Console. Move from a trial to a paid account: a trial sends only to your own number.', ['Open Twilio', 'https://console.twilio.com/']),
                    new Step('Choose who the text comes from. With a name, such as SRE, register the name first: since 1 July 2026 a name that is not in the Australian SMS Sender ID Register shows as "Unverified" or is blocked. Twilio asks for your ABN and sends it to the register. This can take some days. An Australian number needs no name.', ['Read the rules', 'https://www.acma.gov.au/sms-sender-id-register']),
                    new Step('In Messaging, open Geo permissions and allow Australia. Leave other countries off, so nobody can make you pay for them.', ['Open Geo permissions', 'https://console.twilio.com/us1/develop/sms/settings/geo-permissions']),
                    new Step('On the first page of the Console, copy the Account SID and the Auth token into the boxes here, and type the sender.'),
                    new Step('Press Save, then Test, then switch it on.'),
                ],
                ['The ABN of the business', 'A card of the business'],
                [['words' => 'Switch on the texts that you want. Each one has its own switch, because each one costs money.', 'href' => '/admin/modules', 'label' => 'Open switches']],
                [
                    ['problem' => 'The test passes, and no text comes', 'do' => 'The account is still a trial, the sender is not registered, or Australia is off in Geo permissions. In Twilio, open Monitor, then Logs: it says why.'],
                    ['problem' => self::REFUSED, 'do' => 'Copy the Account SID that starts with AC, and the Auth token beside it. An API key that starts with SK does not work here.'],
                ],
            ),
            'abn-lookup' => new Guide(
                'Checks the ABN of each agent, agency, group and business by itself. Without it, a person at SRE looks it up.', 5, 'Free.',
                [
                    new Step('Open the registration of ABN Lookup, accept the agreement and fill in the form.', ['Open the registration', 'https://abr.business.gov.au/Tools/WebServicesAgreement'], [['label' => 'Website, if they ask', 'value' => url('/')]]),
                    new Step('Wait for the email from the Australian Business Register. It has your GUID, a long code with dashes. It can take some days.'),
                    new Step('Copy the GUID into the box here. Press Save, then Test, then switch it on.'),
                ],
                after: [['words' => 'Join as an agent with the ABN 51 824 753 556. It is the example of the register, so the name must come up.']],
                trouble: [['problem' => 'ABN Lookup did not accept this GUID', 'do' => 'Copy it again without a space before or after. A new GUID may need a day before it works.']],
                first: 5,
            ),
            'bank-file' => new Guide(
                'Members get their money from the bank account of SRE. HQ downloads one file, and the bank pays everybody in it.', 10, 'Your bank may charge a little for each file. SRE pays nobody else.',
                [
                    new Step('Ask your business bank: may this account upload a Direct Entry file, also called an ABA file? What is our Direct Entry number, and what is the most we may pay in one day?'),
                    new Step('Write the name of the account, the BSB, the number and the three letters of the bank into the boxes. Press Save, then Test, then switch it on.'),
                    new Step('Pay one small amount to someone at SRE first. Then you know that the bank takes the file.'),
                ],
                ['The person who may upload payments at the bank', 'The accountant has approved the tax rules'],
                [
                    ['words' => 'Fill in the accountant under Settings on this page. Without it no money leaves.'],
                    ['words' => 'The Payments page says what is still missing.', 'href' => '/admin/payouts', 'label' => 'Open payments'],
                ],
                [
                    ['problem' => 'The bank does not take the file', 'do' => 'Look at the three letters of the bank and the Direct Entry number. Ask the bank if it wants the total as a line in the file.'],
                    ['problem' => 'One payment came back', 'do' => 'Open the payment on the Payments page, and press It came back beside the name. The money is in the wallet again.'],
                ],
                'Write the real account here, and pay one small amount first.', settings: ['payouts.accountant', 'payouts.least', 'payouts.most'],
            ),
            'stripe-connect' => new Guide(
                'Members connect once with Stripe, and then Stripe pays them. HQ agrees, and the money goes by itself.', 10, 'Stripe charges for each payment and for each member paid in a month. See the prices of Connect in your Stripe account.',
                [
                    new Step('Open Connect in the Stripe account of SRE. Choose: Buyers will purchase from you, sign-up hosted by Stripe, and the Express Dashboard.', ['Open Stripe Connect', 'https://dashboard.stripe.com/connect']),
                    new Step('Add the name, the logo and the colour of SRE there. Members see them.'),
                    new Step('Come back here. Press Save, then Test, then switch it on. The keys are those of Stripe, so there is nothing to copy.'),
                    new Step('Keep enough money in the Stripe account. Payouts of members come out of it.'),
                ],
                ['Stripe is switched on already'],
                [['words' => 'Members find Stripe on the page Move money to my bank.'], ['words' => 'The Payments page shows each payment.', 'href' => '/admin/payouts', 'label' => 'Open payments']],
                [['problem' => 'There is not enough money in the Stripe account', 'do' => 'Add money at Stripe, then press Try again on the payment. Nobody is paid twice.']],
                'Real money needs the Australian Stripe account of SRE, with Connect open in it.',
            ),
            'xero' => new Guide(
                'Sends invoices, payments and refunds to your books, every 15 minutes.', 30, 'Xero charges a monthly fee for this connection.',
                [
                    new Step('The owner of the Xero organisation signs in to the Xero developer site and presses New app.', ['Open My apps', 'https://developer.xero.com/app/manage'], [['label' => 'App name', 'value' => 'Social Real Estate'], ['label' => 'Company or application URL', 'value' => url('/')]]),
                    new Step('Choose Just my organisation, then the choice for workflow automation and data syncs. Choose a plan and buy it. The smallest plan is enough. A Custom connection that you made earlier works too.'),
                    new Step('On the Configuration page choose these scopes.', copy: [['label' => 'Scopes', 'value' => "accounting.invoices\naccounting.payments\naccounting.contacts"]]),
                    new Step('Xero sends an email to authorise the app. Open it, press Connect, choose your organisation and allow access.'),
                    new Step('On the Configuration page generate a secret. Copy the client ID and the secret into the boxes here.'),
                    new Step('In Xero, open the chart of accounts. Copy the code of your sales account. Add a bank account for Stripe money, allow payments to it, and copy its code.', ['Open the chart of accounts', 'https://go.xero.com/GeneralLedger/ChartOfAccounts.aspx']),
                    new Step('Press Save, then Test, then switch it on.'),
                ],
                ['The owner of the Xero organisation', 'Your accountant, for the two account codes'],
                [['words' => 'Pay a test invoice. It is in Xero within 15 minutes.', 'href' => '/admin/money', 'label' => 'Open money']],
                [['problem' => 'Xero refused these details', 'do' => 'The app is not authorised yet, or a scope is missing. After a change of scopes, Xero asks to authorise it again.']],
            ),
            'google-meet' => new Guide(
                'A new Google Meet room for each booked call and each visit by video.', 25, 'No price for each room. You need one paid person in Google Workspace; a free Gmail account does not work here.',
                [
                    new Step('Make a project in Google Cloud and turn on the Google Meet REST API.', ['Open the Meet API', 'https://console.cloud.google.com/apis/library/meet.googleapis.com']),
                    new Step('Open Service accounts, press Create service account, and give it a name such as SRE video.', ['Open service accounts', 'https://console.cloud.google.com/iam-admin/serviceaccounts']),
                    new Step('Open the new account, then Keys, Add key, Create new key, JSON. A file comes to your computer. Copy its Unique ID (a long number) too.'),
                    new Step('As administrator of your Workspace, open Domain-wide delegation, press Add new, paste the number as Client ID and this as the scope.', ['Open domain-wide delegation', 'https://admin.google.com/ac/owl/domainwidedelegation'], [['label' => 'Scope', 'value' => ServiceTokens::MEET]]),
                    new Step('Open the file with a text editor, copy all of it into Key file here, and type the email of the person in your Workspace.'),
                    new Step('Press Save, then Test, then switch it on. Delete the file from your computer after that.'),
                ],
                ['An administrator of your Google Workspace'],
                [['words' => 'Switch on Video calls. After that people can choose a video call when they book.', 'href' => '/admin/modules', 'label' => 'Open switches']],
                [
                    ['problem' => 'The test says that nobody allowed it', 'do' => 'Step 4 is missing, or the scope has a space in it. A change at Google can take some minutes.'],
                    ['problem' => 'An agent wants to use their own room', 'do' => 'They paste its link under Video calls in their menu. Their own room always comes first.'],
                ],
            ),
            'zoom' => new Guide(
                'A new Zoom meeting for each booked call and each visit by video.', 20, 'One person in Zoom can run one call at a time. For more calls together you pay for more people.',
                [
                    new Step('Sign in to the Zoom App Marketplace as the owner of the account.', ['Open the Marketplace', 'https://marketplace.zoom.us/']),
                    new Step('Press Develop, then Build App, and choose Server-to-Server OAuth App. Give it a name such as SRE video.'),
                    new Step('Copy the Account ID, the Client ID and the Client secret into the boxes here.'),
                    new Step('Under Scopes add this one, then open Activation and activate the app.', copy: [['label' => 'Scope', 'value' => 'meeting:write:meeting:admin']]),
                    new Step('Under Hosts type the email of each person in your Zoom account who may stand behind a call.'),
                    new Step('Press Save, then Test, then switch it on.'),
                ],
                ['The owner of the Zoom account'],
                [['words' => 'Switch on Video calls. After that people can choose a video call when they book.', 'href' => '/admin/modules', 'label' => 'Open switches']],
                [
                    ['problem' => 'Two calls at the same time, and one has no room', 'do' => 'Add another host, or use Google Meet, where many rooms run together. The page of the call then asks people to call by phone.'],
                    ['problem' => 'Zoom ends a call after 40 minutes', 'do' => 'The host has a free plan. Our calls take 30 minutes, private visits at most 60.'],
                ],
            ),
            'do-spaces' => new Guide(
                'Keeps all files apart from the server, in Sydney: photos in one store, private papers in another. The server never fills up, and the files survive when a server is lost.', 20, 'From US$5 a month for both stores together, with 250 GB.',
                [
                    new Step('Sign in to DigitalOcean with the account of SRE. Open Spaces Object Storage, and press Create a Spaces bucket.', ['Open Spaces', 'https://cloud.digitalocean.com/spaces']),
                    new Step('Choose Sydney (SYD1) and Standard storage. Leave the CDN off: our site hands out the photos itself. Give the first store this name. When somebody has the name already, add a word.', copy: [['label' => 'Name of the store for photos', 'value' => 'sre-'.(app()->isProduction() ? 'live' : 'stage').'-photos']]),
                    new Step('Do the same again for the private papers, also in Sydney.', copy: [['label' => 'Name of the store for papers', 'value' => 'sre-'.(app()->isProduction() ? 'live' : 'stage').'-papers']]),
                    new Step('Open the tab Access Keys, and press Create Access Key. Choose Limited access, and only the store for photos, with Read/Write/Delete. Give it a name, and press Create Access Key.', ['Open Access Keys', 'https://cloud.digitalocean.com/spaces/access_keys']),
                    new Step('Copy the access key and the secret key into the boxes for Photos here, at once. The secret shows only once.'),
                    new Step('Make a second key in the same way, only for the store with the papers. Copy it into the boxes for Papers.'),
                    new Step('Press Save, and then Test. We save a small file in both stores, read it, see that a stranger cannot open it, and take it away.'),
                    new Step('Switch it on. New files are copied every five minutes. Then press Copy all files below, for the ones that were here before.'),
                ],
                ['The DigitalOcean account of SRE, with a card', 'Two different stores and two different keys', 'About 20 minutes'],
                [['words' => 'Wait until both lines say that all files are copied and compared.'], ['words' => 'Add a photo to a home, and look at it after ten minutes.']],
                [
                    ['problem' => 'There is no store with this name', 'do' => 'The name is not the same, or the store is not in Sydney. A store cannot move: delete the empty one, and make it again in Sydney.'],
                    ['problem' => 'This key may not open this store', 'do' => 'The key is for the other store, or has only Read. Make a new key with Read/Write/Delete.'],
                    ['problem' => 'This store belongs to another site', 'do' => 'Stage and live each have their own two stores. Make two new ones for this site.'],
                    ['problem' => 'The secret is lost', 'do' => 'Nobody can show it again. Make a new key, type it here, press Test, and delete the old key.'],
                ],
                'Files are always saved on the server first. So uploads go on when the store does not answer, and nothing is lost. Without File storage everything stays on the server, as before.',
            ),
            'cloudflare-r2' => new Guide(
                'Keeps photos and videos apart from the server, so the server stays fast and never fills up.', 15, 'Free up to an amount, then a small price for the space.',
                [
                    new Step('Sign in to Cloudflare, open R2 and turn it on. Cloudflare asks for a card, also for the free amount.', ['Open R2', 'https://dash.cloudflare.com/?to=/:account/r2/overview']),
                    new Step('Press Create bucket. For the location choose Asia-Pacific, or Oceania when it is there. Leave public access off: we hand out the photos ourselves.', copy: [['label' => 'Bucket name', 'value' => 'sre-photos']]),
                    new Step('On the R2 page copy the Account ID. Then press Manage beside API tokens, and make a token.'),
                    new Step('Choose Object Read & Write, and Apply to specific buckets only, with the bucket from step 2.'),
                    new Step('Copy the Access Key ID and the Secret Access Key into the boxes here. The secret shows only once.'),
                    new Step('Press Save, then Test, then switch it on. New photos go there. Older ones stay where they are and keep working.'),
                ],
                ['A card of the business'],
                [['words' => 'Add a photo to a home, and look at the home.']],
                [['problem' => 'Cloudflare could not open this bucket', 'do' => 'The name of the bucket is not the same, or the token is for another bucket.']],
            ),
            'expo' => new Guide(
                'Alerts on iPhones and Android phones that have our app.', 10, 'Free for this use.',
                [
                    new Step('Sign in to Expo with the account of the business and open Access tokens.', ['Open access tokens', 'https://expo.dev/settings/access-tokens']),
                    new Step('Make a token and copy it into the box here. It shows only once.', copy: [['label' => 'Name of the token', 'value' => 'Social Real Estate alerts']]),
                    new Step('On the same page turn on Enhanced push security. Then nobody without this token can send alerts in our name.'),
                    new Step('Press Save, then Test, then switch it on.'),
                ],
                ['The app is in the App Store or in Google Play'],
                [['words' => 'Switch on alerts on phones.', 'href' => '/admin/modules', 'label' => 'Open switches']],
                [['problem' => 'The test passes, and no alert comes', 'do' => 'The person said no to alerts on that phone, or it is quiet time. Alerts are quiet at night.']],
            ),
            'gnaf' => new Guide(
                'Every address in Australia: finding an address, and each home at its place on the map.', 15, 'Free.',
                [
                    new Step('The easy way is the page Addresses in this menu: choose the ZIP on your computer there. The steps below are only for a file with a web address of its own.'),
                    new Step('Open the form for G-NAF Core at Geoscape and fill it in. It is not the page named only G-NAF. They give you a link to the file.', ['Open the form', 'https://geoscape.com.au/request-g-naf-core/']),
                    new Step('Paste it here and choose your states. Start with one: it loads faster.', copy: [['label' => 'To start', 'value' => 'VIC']]),
                    new Step('Press Save, then Test, then switch it on. Loading runs in the background and can take an hour. The result shows on this page.'),
                ],
                after: [['words' => 'Search for a street that you know.', 'href' => '/search', 'label' => 'Open the search'], ['words' => 'A few times a year there is a newer file. Paste its address and switch it on again.']],
                trouble: [['problem' => 'It did not load', 'do' => 'The address at Geoscape changes with each new file. Copy it again.']],
                live: 'The licence needs the credit line that we show, and does not allow using the addresses to send mail.',
            ),
            'school-zones' => new Guide(
                'The school zone of each home in Victoria, and search by school.', 10, 'Free.',
                [
                    new Step('The address for 2027 is filled in already: press Save, then Test, then switch it on. The result shows on this page.'),
                    new Step('For another year, search for "Victorian Government School Zones" at the data site of Victoria, and open that year.', ['Open the data site', 'https://discover.data.vic.gov.au/dataset/?q=school+zones']),
                    new Step('Copy the address of the zip file, not of the page, and paste it here with its year.'),
                ],
                after: [['words' => 'The list of schools and the zones have one page together. It shows what each one does.', 'href' => '/admin/schools', 'label' => 'Open Schools'], ['words' => 'Open a home in Victoria. It names its schools. Do this again each year.']],
                trouble: [['problem' => 'It did not load', 'do' => 'The address must end in .zip.']],
            ),
            'eagle' => new Guide(
                'Compares the homes of each agency with Eagle every night. Homes come by file without it.', 30, 'Ask MRI, the owner of Eagle.',
                [
                    new Step('Ask MRI for access to the Eagle Partner API, and sign their data access agreement.'),
                    new Step('If they ask where the answers go, give this.', copy: [['label' => 'Website', 'value' => url('/')], ...self::address()]),
                    new Step('Copy the client ID and the client secret that they send into the boxes here. Press Save, then Test, then switch it on.'),
                ],
                ['A signed agreement with MRI. This can take weeks.'],
                [['words' => 'Add the Eagle account number of each agency.', 'href' => '/admin/feeds', 'label' => 'Open CRM feeds']],
                settings: ['feeds.alert-email'],
            ),
            'soldly' => new Guide(
                'Agencies and agents connect Soldly with one button, and their homes come by themselves.', 15, 'Free.',
                [
                    new Step('Ask the Soldly team to add Social Real Estate as an app, and send them these two addresses.', copy: [['label' => 'Return address', 'value' => url('/crm/soldly/back')], ['label' => 'Address for news (webhook)', 'value' => url('/soldly/news')]]),
                    new Step('They send you a client ID, a client secret and a webhook secret. Copy them into the boxes here, with the address of Soldly.', copy: [['label' => 'Address of Soldly', 'value' => 'https://soldsolo.com.au']]),
                    new Step('Press Save, then Test, then switch it on.'),
                ],
                after: [['words' => 'Switch on "Connect Soldly with one button".', 'href' => '/admin/modules', 'label' => 'Open switches'], ['words' => 'As an agency, open Integrations and press Connect Soldly.']],
                trouble: [['problem' => 'An agency comes back with an error', 'do' => 'The return address at Soldly must be exactly the one in step 1.'], ['problem' => 'New homes come only after 15 minutes', 'do' => 'The address for news, or the webhook secret, is not right at Soldly.']],
            ),
            'google-sign-in' => self::signIn('Google', 15, [
                new Step('Sign in to Google Cloud with the Google account of the business, and make a project.', ['Open Google Cloud', 'https://console.cloud.google.com/projectcreate'], [['label' => 'Project name', 'value' => 'Social Real Estate']]),
                new Step('Open Google Auth Platform and press Get started. Give the app name and a support email, and choose External.', ['Open Google Auth Platform', 'https://console.cloud.google.com/auth/overview'], [['label' => 'App name', 'value' => 'Social Real Estate']]),
                new Step('Open Clients and press Create client. Choose Web application, and paste this address under Authorised redirect URIs.', ['Open Clients', 'https://console.cloud.google.com/auth/clients'], self::back('google')),
                new Step('Google shows the client ID and the client secret. Copy both into the boxes here now: the secret is shown only once.'),
                new Step('Open Audience and press Publish app. Without this only your own test people can use it.', ['Open Audience', 'https://console.cloud.google.com/auth/audience']),
            ], 'Google says "redirect_uri_mismatch"'),
            'facebook-sign-in' => self::signIn('Facebook', 30, [
                new Step('Sign in to Meta for Developers with the Facebook account of the business. Press Create app, and choose to let people sign in with Facebook.', ['Open my apps', 'https://developers.facebook.com/apps/'], [['label' => 'App name', 'value' => 'Social Real Estate']]),
                new Step('In Facebook Login, open Settings and paste this under Valid OAuth Redirect URIs.', copy: self::back('facebook')),
                new Step('In Permissions, add email. Without it Facebook gives only a name.'),
                new Step('In App settings, open Basic. Fill in these two addresses, then copy the App ID and the App secret into the boxes here.', copy: [['label' => 'Privacy policy URL', 'value' => url('/privacy-policy')], ['label' => 'User data deletion (instructions URL)', 'value' => url('/close-account')]]),
                new Step('Publish the app. Facebook can ask for papers of the business first, and that can take some days.'),
            ], 'Facebook says that the address is blocked', 'People who are not testers see an error', 'The app is not published yet at Facebook.'),
            'linkedin-sign-in' => self::signIn('LinkedIn', 15, [
                new Step('Sign in to LinkedIn Developers and press Create app. It must belong to the LinkedIn page of the business.', ['Open LinkedIn apps', 'https://www.linkedin.com/developers/apps'], [['label' => 'App name', 'value' => 'Social Real Estate'], ['label' => 'Privacy policy URL', 'value' => url('/privacy-policy')]]),
                new Step('In Settings press Verify, and let an admin of the page open the link.'),
                new Step('In Products, ask for Sign In with LinkedIn using OpenID Connect. It comes at once.'),
                new Step('In Auth, paste this under Authorized redirect URLs. Copy the client ID and the primary client secret into the boxes here.', copy: self::back('linkedin')),
            ], 'LinkedIn says that the redirect_uri does not match', 'LinkedIn speaks of a scope', 'Step 3 is missing: Sign In with LinkedIn using OpenID Connect.'),
            default => null,
        };
    }

    /** @param list<Step> $steps */
    private static function signIn(string $name, int $minutes, array $steps, string $wrong, string $problem = '', string $do = ''): Guide
    {
        return new Guide(
            "The {$name} button on the pages Login and Join.", $minutes, 'Free.', [...$steps, new Step('Press Save, then Test, then switch it on.')], ["A {$name} account of the business, not of one person"],
            [
                ['words' => 'Switch on "Sign in with Google, Facebook or LinkedIn". It is one switch for all three.', 'href' => '/admin/modules', 'label' => 'Open switches'],
                ['words' => "Sign out, open Login and press {$name}. An email that is new here goes to Join, with the name filled in."],
            ],
            [
                ['problem' => $wrong, 'do' => 'The address there must be exactly the one above, with https:// and without a / at the end.'],
                ...($problem === '' ? [] : [['problem' => $problem, 'do' => $do]]),
                ['problem' => 'It still asks for a code', 'do' => $name === 'Google' ? 'That is right for the team and for people who work with details of others: they take a second step.' : "The first time we send a code to the email, because {$name} does not promise that it is theirs. After that one press is enough."],
            ],
        );
    }

    /** @return list<array{label: string, value: string}> */
    private static function back(string $provider): array
    {
        return [['label' => 'Return address', 'value' => url("/sign-in-with/{$provider}/back")]];
    }

    /** @return list<array{label: string, value: string}> where our calls come from, when we know it */
    private static function address(): array
    {
        $known = config('app.server_address');
        // On the test server the name leads straight to the server. On the live one Cloudflare stands between.
        $address = is_string($known) && $known !== '' ? $known : (config('app.env') === 'staging' ? (gethostbyname((string) parse_url(url('/'), PHP_URL_HOST))) : '');

        return filter_var($address, FILTER_VALIDATE_IP) === false ? [] : [['label' => 'Address of our server', 'value' => $address]];
    }
}
