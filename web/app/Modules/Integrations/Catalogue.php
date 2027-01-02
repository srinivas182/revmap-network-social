<?php

declare(strict_types=1);

namespace App\Modules\Integrations;

use App\Modules\Integrations\Contracts\StripeVersion;
use App\Platform\Settings\Settings;
use App\Platform\Support\ServiceTokens;
use App\Platform\Support\SpacesStore;
use Aws\Exception\AwsException;
use Aws\S3\S3Client;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Throwable;

/**
 * Every outside service the platform knows. To add one, add an entry here.
 * Test addresses are fixed in code, so a form can never point them elsewhere.
 */
final class Catalogue
{
    /** Data files may come only from government sites and Geoscape. */
    private const OFFICIAL = '#^https://([a-z0-9-]+\.)*(gov\.au|geoscape\.com\.au)/\S+$#i';

    /** @return array<string, Service> */
    public function all(): array
    {
        $services = [
            new Service(
                'stripe', 'Stripe', 'Payments', 'Card, PayTo and direct debit payments.',
                [
                    new Field('publishable_key', 'Publishable key', 'Starts with pk_', secret: false, pattern: '/^pk_(test|live)_\w+$/'),
                    new Field('secret_key', 'Secret key', 'Starts with sk_ or rk_', pattern: '/^(sk|rk)_(test|live)_\w+$/'),
                    new Field('webhook_secret', 'Webhook secret', 'Starts with whsec_', pattern: '/^whsec_\S+$/'),
                ],
                $this->testStripe(...),
            ),
            new Service(
                'bank-file', 'Bank transfer by SRE', 'Payments', 'Pays members from the bank account of SRE, with one file for all.',
                [
                    new Field('account_name', 'Name of the account', 'As the bank writes it', secret: false, max: 60),
                    new Field('bsb', 'BSB', '6 numbers, such as 063-000', secret: false, pattern: '/^\d{3}-?\d{3}$/'),
                    new Field('number', 'Account number', '5 to 9 numbers', pattern: '/^\d{5,9}$/'),
                    new Field('bank', 'Short name of the bank', 'Three letters, such as ANZ, CBA, NAB or WBC', secret: false, pattern: '/^[A-Z]{3}$/'),
                    new Field('user_id', 'Direct Entry number', '6 numbers from your bank. Many banks take 000000', secret: false, pattern: '/^\d{6}$/', suggested: '000000'),
                    new Field('balance', 'Total as a line in the file', 'Ask your bank if it wants this. Most do not', secret: false, options: ['No', 'Yes'], suggested: 'No'),
                ],
                fn (array $keys): TestResult => new TestResult(true, 'The details have the right form. Your bank checks them when you upload the first file, so start with one small payment.'),
            ),
            new Service('stripe-connect', 'Stripe payouts (Connect)', 'Payments', 'Pays members through Stripe. It uses the keys of Stripe above.', [], fn (): TestResult => $this->testConnect()),
            new Service('monoova', 'Monoova', 'Payments', 'Pays members in real time, by BSB or PayID.', planned: 'After the contract with Monoova'),
            new Service(
                'brevo', 'Brevo', 'Messages', 'Sends email, such as codes, alerts and receipts.',
                [new Field('api_key', 'API key', 'Starts with xkeysib-', pattern: '/^xkeysib-\S+$/')],
                $this->testBrevo(...),
            ),
            new Service(
                'twilio', 'Twilio SMS', 'Messages', 'Sends codes and reminders by SMS.',
                [
                    new Field('account_sid', 'Account SID', 'Starts with AC', secret: false, pattern: '/^AC[0-9a-f]{32}$/i'),
                    new Field('auth_token', 'Auth token'),
                    new Field('sender', 'Sender name or number', 'The name or number people see', secret: false),
                ],
                fn (array $keys): TestResult => $this->read(
                    $this->http()->withBasicAuth($keys['account_sid'], $keys['auth_token'])
                        ->get("https://api.twilio.com/2010-04-01/Accounts/{$keys['account_sid']}.json"),
                    'Twilio accepted the details.',
                ),
            ),
            new Service(
                'expo', 'Phone alerts (Expo)', 'Messages', 'Carries alerts from here to iPhones and Android phones.',
                [new Field('access_token', 'Access token', 'From the Expo account of the company')],
                fn (array $keys): TestResult => $this->read(
                    $this->http()->withToken($keys['access_token'])->post('https://exp.host/--/api/v2/push/getReceipts', ['ids' => ['00000000-0000-0000-0000-000000000000']]),
                    'Expo accepted the token.',
                ),
            ),
            new Service(
                'do-spaces', 'File storage (DigitalOcean Spaces)', 'Files', 'Keeps photos and private papers in Sydney, apart from the server.',
                [
                    new Field('photos_bucket', 'Photos: name of the store', 'Such as '.self::store('photos'), secret: false, pattern: '/^[a-z0-9][a-z0-9-]{1,61}[a-z0-9]$/', suggested: self::store('photos')),
                    new Field('photos_key', 'Photos: access key', 'It starts with DO', pattern: '/^\\S{10,}$/'),
                    new Field('photos_secret', 'Photos: secret key', 'It shows only once', pattern: '/^\\S{20,}$/'),
                    new Field('papers_bucket', 'Papers: name of the store', 'Such as '.self::store('papers'), secret: false, pattern: '/^[a-z0-9][a-z0-9-]{1,61}[a-z0-9]$/', suggested: self::store('papers')),
                    new Field('papers_key', 'Papers: access key', 'Another key than for the photos', pattern: '/^\\S{10,}$/'),
                    new Field('papers_secret', 'Papers: secret key', 'It shows only once', pattern: '/^\\S{20,}$/'),
                ],
                $this->testSpaces(...), onlyOne: true,
            ),
            new Service(
                'cloudflare-r2', 'Cloudflare R2', 'Files', 'Another place for public photos. Not needed with File storage.',
                [
                    new Field('account_id', 'Account ID', secret: false, pattern: '/^[0-9a-f]{32}$/i'),
                    new Field('bucket', 'Bucket name', secret: false, pattern: '/^[a-z0-9][a-z0-9-]{1,61}[a-z0-9]$/'),
                    new Field('access_key_id', 'Access key ID'),
                    new Field('secret_access_key', 'Secret access key'),
                ],
                $this->testR2(...), onlyOne: true,
            ),
            ...array_map(fn (string $name): Service => new Service(
                Str::lower($name).'-sign-in', "Sign in with {$name}", 'Sign-in', "Lets people join and sign in with their {$name} account.",
                match ($name) {
                    'Google' => [new Field('client_id', 'Client ID', 'Ends in .apps.googleusercontent.com', secret: false, pattern: '/^[\w-]+\.apps\.googleusercontent\.com$/'), new Field('client_secret', 'Client secret', 'Starts with GOCSPX-')],
                    'Facebook' => [new Field('client_id', 'App ID', 'Only numbers', secret: false, pattern: '/^\d{8,20}$/'), new Field('client_secret', 'App secret', pattern: '/^[0-9a-f]{32}$/i')],
                    default => [new Field('client_id', 'Client ID', secret: false, pattern: '/^\w{8,40}$/'), new Field('client_secret', 'Primary client secret')],
                },
                fn (array $keys): TestResult => $this->testSignIn($name, $keys),
            ), ['Google', 'Facebook', 'LinkedIn']),
            new Service(
                'abn-lookup', 'ABN Lookup', 'Checks', 'Checks a business with the government register.',
                [new Field('guid', 'Your GUID', 'Sent to you by ABN Lookup', pattern: '/^[0-9a-f-]{36}$/i')],
                $this->testAbnLookup(...),
            ),
            new Service(
                'anthropic', 'AI assistant (Anthropic)', 'AI', 'Powers Ask SRE and Draft with AI.',
                [new Field('api_key', 'API key', 'Starts with sk-ant-', pattern: '/^sk-ant-\S+$/')],
                $this->testAnthropic(...),
            ),
            new Service(
                'openai', 'Voice (OpenAI)', 'AI', 'Turns speech into words, so people can speak to Ask SRE.',
                [new Field('api_key', 'API key', 'Starts with sk-', pattern: '/^sk-(?!ant-)\S+$/')],
                $this->testOpenAi(...),
            ),
            new Service(
                'eagle', 'Eagle CRM (MRI)', 'Listings', 'Compares each agency\'s homes with Eagle every night. Listings come by file without it.',
                [new Field('client_id', 'Client ID', secret: false), new Field('client_secret', 'Client secret')],
                fn (array $keys): TestResult => $this->read(
                    $this->http()->withBasicAuth($keys['client_id'], $keys['client_secret'])->post('https://www.eagleagent.com.au/api/v3/partner_graphql/token'),
                    'Eagle accepted these details.',
                ),
            ),
            new Service(
                'openstreetmap', 'OpenStreetMap', 'Maps', 'A free map with no key, served by OpenFreeMap.', [],
                fn (): TestResult => $this->read($this->http()->get('https://tiles.openfreemap.org/styles/liberty'), 'The map is there.'), onlyOne: true,
            ),
            new Service(
                'google-maps', 'Google Maps', 'Maps', 'The Google map people know. Google charges for each view above its free amount.',
                [new Field('api_key', 'API key', 'Starts with AIza', pattern: '/^AIza[\w-]{30,}$/')],
                fn (array $keys): TestResult => $this->read(Maps::ask($keys['api_key']), 'Google accepted the key.'), onlyOne: true,
            ),
            new Service(
                'maptiler', 'MapTiler', 'Maps', 'OpenStreetMap data with a paid promise of service.',
                [new Field('api_key', 'API key', pattern: '/^[A-Za-z0-9]{10,40}$/'), new Field('style', 'Map style', 'Such as streets-v2', secret: false, pattern: '/^[A-Za-z0-9-]{3,60}$/')],
                fn (array $keys): TestResult => $this->read($this->http()->withHeaders(['Origin' => url('/'), 'Referer' => url('/')])->get("https://api.maptiler.com/maps/{$keys['style']}/style.json", ['key' => $keys['api_key']]), 'MapTiler accepted the key.'), onlyOne: true,
            ),
            new Service(
                'other-map', 'Another map', 'Maps', 'Any map provider that gives a MapLibre style address.',
                [new Field('style', 'Style address', 'Starts with https:// and gives a style.json', secret: false, pattern: '#^https://[a-z0-9.-]+\.[a-z]{2,}/\S+$#i')],
                fn (array $keys): TestResult => ($answer = $this->http()->get($keys['style']))->successful() && ! isset($answer['layers']) ? new TestResult(false, 'This address does not give a map style.') : $this->read($answer, 'The map style is there.'), onlyOne: true,
            ),
            new Service(
                'gnaf', 'Addresses (G-NAF Core)', 'Australian data', 'Every address in Australia with its place on the map, from the official file by Geoscape.',
                [new Field('address', 'Download address', 'A .zip or .psv file', secret: false, pattern: self::OFFICIAL), new Field('states', 'States', 'Such as VIC, or VIC,NSW. Fewer states load faster.', secret: false, pattern: '/^(VIC|NSW|QLD|WA|SA|TAS|ACT|NT)(,(VIC|NSW|QLD|WA|SA|TAS|ACT|NT))*$/', suggested: 'VIC')],
                fn (array $keys): TestResult => $this->file($keys['address']),
                page: '/admin/addresses',
            ),
            new Service(
                'school-zones', 'Schools and school zones', 'Australian data', 'The list of all schools, and the zones of government schools in Victoria. Both on one page.',
                [new Field('address', 'Download address', 'The .zip from data.vic.gov.au', secret: false, pattern: self::OFFICIAL, suggested: 'https://content.vic.gov.au/sites/default/files/2026-10/dv419_DataVic_School_Zones_2027_MAR26_0.zip'), new Field('year', 'School year', 'Such as 2027', secret: false, pattern: '/^20\d\d$/', suggested: '2027')],
                fn (array $keys): TestResult => $this->file($keys['address']),
                page: '/admin/schools',
            ),
            new Service(
                'meta-posts', 'Post to Facebook and Instagram', 'Social', 'Members connect their Page once and post with one press.',
                [new Field('app_id', 'App ID', secret: false, pattern: '/^\d{8,20}$/'), new Field('app_secret', 'App secret')],
                fn (array $keys): TestResult => $this->testSignIn('Facebook', ['client_id' => $keys['app_id'], 'client_secret' => $keys['app_secret']]),
            ),
            new Service(
                'linkedin-posts', 'Post to LinkedIn', 'Social', 'Members connect their profile once and post with one press.',
                [new Field('client_id', 'Client ID', secret: false), new Field('client_secret', 'Client secret')],
                fn (array $keys): TestResult => $this->testSignIn('LinkedIn', $keys, '/social/back/linkedin'),
            ),
            new Service(
                'google-analytics', 'Google Analytics', 'Visitors', 'Shows which pages people open and where they come from.',
                [new Field('measurement_id', 'Measurement ID', 'Starts with G-', secret: false, pattern: '/^G-[A-Z0-9]{6,14}$/')],
                fn (array $keys): TestResult => $this->read($this->http()->get('https://www.googletagmanager.com/gtag/js', ['id' => $keys['measurement_id']]), 'Google knows this ID.'),
            ),
            new Service(
                'meta-pixel', 'Meta Pixel (Facebook)', 'Visitors', 'Shows which Facebook and Instagram adverts bring people.',
                [new Field('pixel_id', 'Pixel ID', 'About 15 numbers', secret: false, pattern: '/^\d{10,20}$/')],
                fn (array $keys): TestResult => $this->read($this->http()->get("https://connect.facebook.net/signals/config/{$keys['pixel_id']}"), 'Meta knows this ID.'),
            ),
            new Service('whatsapp', 'WhatsApp', 'Messages', 'Alerts and chat on WhatsApp.', planned: 'Sprint 11'),
            new Service(
                'xero', 'Xero', 'Payments', 'Sends invoices, payments and refunds to your books, every 15 minutes.',
                [
                    new Field('client_id', 'Client ID', secret: false), new Field('client_secret', 'Client secret'),
                    new Field('sales_code', 'Sales account code', 'Such as 200, from your chart of accounts', secret: false, pattern: '/^[A-Za-z0-9.-]{1,10}$/'),
                    new Field('bank_code', 'Account code for Stripe money', 'An account that can take payments', secret: false, pattern: '/^[A-Za-z0-9.-]{1,10}$/'),
                ],
                $this->testXero(...),
            ),
            new Service(
                'soldly', 'Soldly', 'CRM', 'Agencies and agents connect Soldly with one button.',
                [
                    new Field('address', 'Address of Soldly', 'Such as https://soldsolo.com.au', secret: false, pattern: '#^https://([a-z0-9-]+\.)*(soldly|soldsolo)\.com\.au/?$#'),
                    new Field('client_id', 'Client ID', secret: false), new Field('client_secret', 'Client secret'), new Field('webhook_secret', 'Webhook secret'),
                ],
                $this->testSoldly(...),
            ),
            new Service('calendars', 'Google, Outlook and Apple calendars', 'Visits', 'Adds visits to calendars.', planned: 'Sprint 10'),
            new Service(
                'google-meet', 'Google Meet', 'Video calls', 'Makes a new video room for each booked call or visit. Many rooms can run together.',
                [new Field('key_file', 'Key file', 'Open the .json file and paste all of it', max: 5000), new Field('person', 'Person in Google Workspace', 'The email that the rooms belong to', secret: false, pattern: '/^[^\s@]+@[^\s@]+\.[^\s@]+$/')],
                function (array $keys): TestResult {
                    $answer = ServiceTokens::google($keys);

                    return match (true) {
                        $answer === null => new TestResult(false, 'This is not a whole key file. Open the .json file, copy all of it and paste it again.'),
                        in_array($answer->json('error'), ['unauthorized_client', 'access_denied'], true) => new TestResult(false, 'Google knows the key, but nobody allowed it for your Workspace yet. That is step 4.'),
                        in_array($answer->json('error'), ['invalid_grant', 'invalid_client'], true) => new TestResult(false, 'Google refused this key or this person. Check the email, and that the key was not removed.'),
                        default => $this->read($answer, 'Google accepted the key.'),
                    };
                },
            ),
            new Service(
                'zoom', 'Zoom', 'Video calls', 'Makes a new video room for each booked call or visit. Each host can run one call at a time.',
                [
                    new Field('account_id', 'Account ID', secret: false), new Field('client_id', 'Client ID', secret: false), new Field('client_secret', 'Client secret'),
                    new Field('hosts', 'Hosts', 'Emails of people in your Zoom account, with commas. Two hosts can run two calls together.', secret: false, pattern: '/^\s*[^\s@,]+@[^\s@,]+\.[^\s@,]+(\s*,\s*[^\s@,]+@[^\s@,]+\.[^\s@,]+)*\s*$/'),
                ],
                function (array $keys): TestResult {
                    $answer = ServiceTokens::zoom($keys);

                    return $answer->successful() && ! str_contains((string) $answer->json('scope'), 'meeting:write') ? new TestResult(false, 'Zoom accepted the details, but the app may not make meetings yet. Add the scope meeting:write:meeting:admin.')
                        : ($answer->status() === 400 ? new TestResult(false, 'Zoom refused these details. Check them, and that the app is activated.') : $this->read($answer, 'Zoom accepted the details.'));
                },
            ),
        ];

        return array_combine(array_column($services, 'key'), $services);
    }

    private function file(string $address): TestResult
    {
        $answer = Http::timeout(20)->connectTimeout(5)->withOptions(['allow_redirects' => ['max' => 3, 'protocols' => ['https']]])->head($address);
        $size = (int) $answer->header('Content-Length');

        return $answer->successful() ? new TestResult(true, 'The file is there'.($size > 0 ? ' ('.Number::fileSize($size).')' : '').'. Switch it on to load it.') : $this->read($answer, '');
    }

    private function http(): PendingRequest
    {
        return Http::timeout(10)->connectTimeout(5)->withoutRedirecting()->acceptJson();
    }

    private function read(Response $response, string $success): TestResult
    {
        return match (true) {
            $response->successful() => new TestResult(true, $success),
            in_array($response->status(), [401, 403], true) => new TestResult(false, 'The service refused these details. Check them and try again.'),
            $response->status() === 429 => new TestResult(false, 'The service is busy. Try again in a minute.'),
            default => new TestResult(false, "The service answered with an error ({$response->status()}). Try again soon."),
        };
    }

    /** Payouts share the keys of Stripe. Connect must be open there, and Stripe says so only when we ask for an account. */
    private function testConnect(): TestResult
    {
        $stripe = Integration::query()->find('stripe');

        if ($stripe === null || ! $stripe->is_on) {
            return new TestResult(false, 'Switch on Stripe first. The payouts use the same keys.');
        }

        $keys = $stripe->credentials;
        $ask = fn (string $path): Response => $this->http()->withToken($keys['secret_key'])->withHeaders(['Stripe-Version' => StripeVersion::NOW])->get("https://api.stripe.com/v1/{$path}");
        $us = $ask('account');
        $all = $us->successful() ? $ask('accounts?limit=1') : $us;

        if ($all->clientError() && $all->status() !== 429) {
            return new TestResult(false, 'Stripe says: '.mb_substr((string) $all->json('error.message', 'no reason given'), 0, 200));
        }

        $isTest = preg_match('/^(sk|rk)_test_/', $keys['secret_key']) === 1;

        if ($us->json('country') !== 'AU' && ! $isTest) {
            return new TestResult(false, 'Real payouts need an Australian Stripe account.');
        }

        return $this->read($all, $us->json('country') === 'AU' ? 'Stripe answers, and the account is Australian.' : 'Stripe answers. This account is not Australian, so it is for testing only.');
    }

    /**
     * Opens a real payment page of one dollar and closes it again. So a key that may not take payments does not pass.
     *
     * @param  array<string, string>  $keys
     */
    private function testStripe(array $keys): TestResult
    {
        $stripe = fn (): PendingRequest => $this->http()->withToken($keys['secret_key'])->withHeaders(['Stripe-Version' => StripeVersion::NOW])->asForm();
        $page = $stripe()->post('https://api.stripe.com/v1/checkout/sessions', ['mode' => 'payment', 'success_url' => url('/'), 'allowed_payment_method_types' => ['card'], 'line_items' => [['quantity' => 1, 'price_data' => ['currency' => 'aud', 'unit_amount' => 100, 'product_data' => ['name' => 'Test by SRE']]]]]);

        if ($page->clientError() && $page->status() !== 429) {
            return new TestResult(false, 'Stripe says: '.mb_substr((string) $page->json('error.message', 'no reason given'), 0, 200));
        }

        $page->successful() && rescue(fn () => $stripe()->post("https://api.stripe.com/v1/checkout/sessions/{$page->json('id')}/expire"), report: false);

        $result = $this->read($page, 'Stripe accepted the keys. We opened a payment page and closed it again, so you see no page here.');

        if (! $result->ok) {
            return $result;
        }

        if (str_contains($keys['publishable_key'], '_live_') !== str_contains($keys['secret_key'], '_live_')) {
            return new TestResult(false, 'One key is for test mode and the other for live mode. Take both from the same mode.');
        }

        // The publishable key can do almost nothing. Stripe still says 401 when it does not know it, and 400 when it does.
        if ($this->http()->withToken($keys['publishable_key'])->asForm()->post('https://api.stripe.com/v1/tokens')->status() === 401) {
            return new TestResult(false, 'Stripe does not know the publishable key. Copy it again. The secret key is right.');
        }

        return new TestResult(true, $result->message.$this->stripeHook($keys['secret_key']));
    }

    /** Stripe never shows a signing secret again, so we can only look whether it knows our address. */
    private function stripeHook(string $key): string
    {
        $all = $this->http()->withToken($key)->withHeaders(['Stripe-Version' => StripeVersion::NOW])->get('https://api.stripe.com/v1/webhook_endpoints', ['limit' => 100]);

        if (! $all->successful()) {
            return '';
        }

        $ours = collect((array) $all->json('data'))->firstWhere('url', url('/stripe/news'));

        return match (true) {
            $ours === null => ' But no webhook in Stripe has the address '.url('/stripe/news').'. Do the webhook steps on this page.',
            ($ours['status'] ?? '') !== 'enabled' => ' But the webhook is switched off in Stripe. Switch it on there.',
            default => ' The webhook is there too. The first payment shows whether its signing secret is right.',
        };
    }

    /**
     * A good key is not enough: Brevo also drops every email from a sender that it does not know.
     *
     * @param  array<string, string>  $keys
     */
    private function testBrevo(array $keys): TestResult
    {
        $ask = fn (string $path): Response => $this->http()->withHeaders(['api-key' => $keys['api_key']])->get("https://api.brevo.com/v3/{$path}");
        $account = $this->read($ask('account'), 'Brevo accepted the key.');
        $sender = Str::lower((string) app(Settings::class)->real('messages.sender-email'));

        if (! $account->ok || $sender === '') {
            return $account;
        }

        $senders = $ask('senders')->json('senders');
        $domains = $ask('senders/domains')->json('domains');

        // Not answered is not the same as not known.
        if (! is_array($senders) || ! is_array($domains)) {
            return $account;
        }

        $isKnown = collect($senders)->contains(fn (array $one): bool => Str::lower((string) ($one['email'] ?? '')) === $sender && ($one['active'] ?? false) === true)
            || collect($domains)->contains(fn (array $one): bool => str_ends_with($sender, '@'.Str::lower((string) ($one['domain_name'] ?? '?'))) && ($one['authenticated'] ?? false) === true);

        return $isKnown ? new TestResult(true, "Brevo accepted the key, and knows {$sender}.") : new TestResult(false, "The key works, but {$sender} is not a confirmed sender in Brevo. Confirm it there, or change the sender email under Settings below.");
    }

    /**
     * The list of models answers without credits. Only a real question shows that the account can pay.
     *
     * @param  array<string, string>  $keys
     */
    private function testAnthropic(array $keys): TestResult
    {
        $answer = $this->http()->timeout(30)->withHeaders(['x-api-key' => $keys['api_key'], 'anthropic-version' => '2023-06-01'])
            ->post('https://api.anthropic.com/v1/messages', ['model' => app(Settings::class)->real('assistant.model'), 'max_tokens' => 1, 'messages' => [['role' => 'user', 'content' => 'Hello']]]);

        return match (true) {
            str_contains(Str::lower((string) $answer->json('error.message')), 'credit') => new TestResult(false, 'The key works, but the account has no credits. Add some under Billing in the Claude Console.'),
            $answer->status() === 404 => new TestResult(false, 'The key works, but there is no model with the name in Settings below.'),
            default => $this->read($answer, 'Anthropic accepted the key and answered.'),
        };
    }

    /** @param array<string, string> $keys */
    private function testOpenAi(array $keys): TestResult
    {
        $settings = app(Settings::class);
        $answer = $this->http()->timeout(20)->withToken($keys['api_key'])->get(($settings->real('assistant.voice-australia') === true ? 'https://au.api.openai.com' : 'https://api.openai.com').'/v1/models/'.rawurlencode((string) $settings->real('assistant.voice-model')));

        return $answer->status() === 404 ? new TestResult(false, 'The key works, but there is no model with the name in Settings below.') : $this->read($answer, 'OpenAI accepted the key and knows the model.');
    }

    /** @param array<string, string> $keys */
    private function testSoldly(array $keys): TestResult
    {
        $answer = $this->http()->post(rtrim($keys['address'], '/').'/api/v2/oauth/token', ['grant_type' => 'client_credentials', 'client_id' => $keys['client_id'], 'client_secret' => $keys['client_secret']]);

        // A live app may not sign in by itself, and says so. That still proves the keys.
        return $answer->successful() || $answer->json('error') === 'unauthorized_client' ? new TestResult(true, 'Soldly knows these keys.')
            : new TestResult(false, $answer->json('error') === 'invalid_client' ? 'Soldly does not know these keys. Please copy them again.' : "Soldly answered {$answer->status()}. Please try again later.");
    }

    /** @param array<string, string> $keys */
    private function testXero(array $keys): TestResult
    {
        $token = $this->http()->withBasicAuth($keys['client_id'], $keys['client_secret'])->asForm()->post('https://identity.xero.com/connect/token', ['grant_type' => 'client_credentials', 'scope' => 'accounting.invoices accounting.payments accounting.contacts']);

        return ! $token->successful() ? new TestResult(false, 'Xero refused these details. Check them, the three scopes, and that the Xero owner has approved the connection.')
            : $this->read($this->http()->withToken((string) $token->json('access_token'))->get('https://api.xero.com/api.xro/2.0/Contacts', ['page' => 1, 'pageSize' => 1]), 'Xero accepted the connection.');
    }

    /**
     * We ask with a made-up code. A right key gets "wrong code", a wrong key gets "unknown app".
     *
     * @param  array<string, string>  $keys
     */
    private function testSignIn(string $name, array $keys, ?string $way = null): TestResult
    {
        $app = ['client_id' => $keys['client_id'], 'client_secret' => $keys['client_secret']];

        if ($name === 'Facebook') {
            $answer = $this->http()->get('https://graph.facebook.com/v26.0/oauth/access_token', [...$app, 'grant_type' => 'client_credentials']);

            return $answer->status() === 400 ? new TestResult(false, 'Facebook refused these details. Check them and try again.') : $this->read($answer, 'Facebook accepted the details.');
        }

        $back = url($way ?? '/sign-in-with/'.Str::lower($name).'/back');
        $answer = $this->http()->asForm()->post($name === 'Google' ? 'https://oauth2.googleapis.com/token' : 'https://www.linkedin.com/oauth/v2/accessToken', [...$app, 'grant_type' => 'authorization_code', 'code' => 'test', 'redirect_uri' => $back]);

        return match (true) {
            $answer->serverError(), $answer->status() === 429 => $this->read($answer, ''),
            $answer->json('error') === 'redirect_uri_mismatch', $answer->json('error') === 'invalid_redirect_uri' => new TestResult(false, "{$name} knows the app, but not the return address. Add {$back} there."),
            in_array($answer->json('error'), ['invalid_grant', 'invalid_request'], true) => new TestResult(true, "{$name} accepted the details."),
            default => new TestResult(false, "{$name} refused these details. Check them and try again."),
        };
    }

    /** @param array<string, string> $keys */
    private function testAbnLookup(array $keys): TestResult
    {
        // The Australian Taxation Office's own ABN, which is public.
        $response = $this->http()->get('https://abr.business.gov.au/json/AbnDetails.aspx', [
            'abn' => '51824753556', 'guid' => $keys['guid'],
        ]);

        if (! $response->successful()) {
            return $this->read($response, '');
        }

        // The answer is wrapped as callback({...}).
        $data = json_decode((string) preg_replace('/^[^(]*\(|\)\s*;?\s*$/', '', $response->body()), true);
        $accepted = is_array($data) && ($data['Message'] ?? '') === '' && ($data['Abn'] ?? '') !== '';

        return $accepted
            ? new TestResult(true, 'ABN Lookup accepted your GUID.')
            : new TestResult(false, 'ABN Lookup did not accept this GUID.');
    }

    /** Stage and live have their own stores, so the name says which one it is. */
    private static function store(string $what): string
    {
        return 'sre-'.(app()->isProduction() ? 'live' : 'stage')."-{$what}";
    }

    /** @param array<string, string> $keys */
    private function testSpaces(array $keys): TestResult
    {
        if ($keys['photos_bucket'] === $keys['papers_bucket']) {
            return new TestResult(false, 'Photos and papers need two different stores.');
        }

        foreach (['photos' => 'Photos', 'papers' => 'Papers'] as $key => $name) {
            $wrong = $this->lookAtStore($keys["{$key}_bucket"], $keys["{$key}_key"], $keys["{$key}_secret"]);

            if ($wrong !== null) {
                return new TestResult(false, "{$name}: {$wrong}");
            }
        }

        return new TestResult(true, 'Both stores work: we saved a file, read it, and a stranger could not open it. Then we took it away.');
    }

    /** Null when all is good. Saves, reads, looks from outside, and deletes. */
    private function lookAtStore(string $bucket, string $key, string $secret): ?string
    {
        $path = 'check-'.Str::lower(Str::random(20)).'.txt';

        try {
            $disk = SpacesStore::disk($bucket, $key, $secret);
            $owner = $disk->exists(SpacesStore::MARK) ? trim((string) $disk->get(SpacesStore::MARK)) : null;

            if ($owner !== null && $owner !== SpacesStore::site()) {
                return "this store belongs to {$owner}. This site is ".SpacesStore::site().'. Make another store here.';
            }

            $disk->put($path, $words = Str::random(40), 'private');

            if ($disk->get($path) !== $words) {
                return 'we saved a file, and read something else. Try again soon.';
            }

            $isOpen = Http::timeout(10)->get(SpacesStore::address($bucket, $path))->successful();
            $disk->delete($path);

            if ($isOpen) {
                return 'strangers can open the files. In DigitalOcean open the store, Settings, and restrict the access.';
            }

            $owner === null && $disk->put(SpacesStore::MARK, SpacesStore::site(), 'private');
        } catch (ConnectionException) {
            return 'we could not look at the store from outside. Try again soon.';
        } catch (Throwable $no) {
            $inner = $no;

            while ($inner !== null && ! $inner instanceof AwsException) {
                $inner = $inner->getPrevious();
            }

            return match ($inner?->getAwsErrorCode()) {
                'NoSuchBucket' => 'there is no store with this name. Look at the name, and that it is in Sydney.', 'InvalidAccessKeyId' => 'the access key is not right. Copy it again.', 'SignatureDoesNotMatch' => 'the secret key is not right. It shows only once, so make a new key.',
                'AccessDenied' => 'this key may not open this store. Give it Read/Write/Delete for this store.', default => 'we could not open it. Look at the name and the two keys.',
            };
        }

        return null;
    }

    /** @param array<string, string> $keys */
    private function testR2(array $keys): TestResult
    {
        try {
            (new S3Client([
                'version' => 'latest',
                'region' => 'auto',
                'endpoint' => "https://{$keys['account_id']}.r2.cloudflarestorage.com",
                'credentials' => ['key' => $keys['access_key_id'], 'secret' => $keys['secret_access_key']],
                'http' => ['timeout' => 10, 'connect_timeout' => 5],
                'retries' => 0,
            ]))->headBucket(['Bucket' => $keys['bucket']]);
        } catch (AwsException) {
            return new TestResult(false, 'Cloudflare could not open this bucket. Check the bucket name and key.');
        }

        return new TestResult(true, 'Cloudflare opened the bucket.');
    }
}
