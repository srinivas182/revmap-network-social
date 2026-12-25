<?php

declare(strict_types=1);

namespace App\Modules\Integrations;

use Aws\Exception\AwsException;
use Aws\S3\S3Client;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Number;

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
                [
                    'Sign in to the Stripe dashboard and open Developers, then API keys.',
                    'Copy the publishable key and the secret key. Use test keys until launch.',
                    'Open Webhooks, add this site, and copy the signing secret.',
                    'Paste all three here, save, then press Test.',
                ],
                fn (array $keys): TestResult => $this->read(
                    $this->http()->withToken($keys['secret_key'])->get('https://api.stripe.com/v1/balance'),
                    'Stripe accepted the key.',
                ),
            ),
            new Service(
                'airwallex', 'Airwallex', 'Payments', 'Pays members and groups.',
                [
                    new Field('mode', 'Account', 'Choose Demo until payouts are approved', secret: false, options: ['Demo', 'Live']),
                    new Field('client_id', 'Client ID', secret: false),
                    new Field('api_key', 'API key'),
                ],
                [
                    'Sign in to Airwallex and open Settings, then Developer, then API keys.',
                    'Create a key for this platform only, with the smallest access that allows payouts.',
                    'Paste the client ID and key here, save, then press Test.',
                ],
                fn (array $keys): TestResult => $this->read(
                    $this->http()
                        ->withHeaders(['x-client-id' => $keys['client_id'], 'x-api-key' => $keys['api_key']])
                        ->post(($keys['mode'] === 'Live' ? 'https://api.airwallex.com' : 'https://api.sandbox.airwallex.com').'/api/v1/authentication/login'),
                    "Airwallex accepted the {$keys['mode']} key.",
                ),
            ),
            new Service(
                'brevo', 'Brevo', 'Messages', 'Sends email, such as codes, alerts and receipts.',
                [new Field('api_key', 'API key', 'Starts with xkeysib-', pattern: '/^xkeysib-\S+$/')],
                [
                    'Sign in to Brevo and open SMTP and API, then API keys.',
                    'Create a key named Social Real Estate.',
                    'Paste it here, save, then press Test.',
                ],
                fn (array $keys): TestResult => $this->read(
                    $this->http()->withHeaders(['api-key' => $keys['api_key']])->get('https://api.brevo.com/v3/account'),
                    'Brevo accepted the key.',
                ),
            ),
            new Service(
                'twilio', 'Twilio SMS', 'Messages', 'Sends codes and reminders by SMS.',
                [
                    new Field('account_sid', 'Account SID', 'Starts with AC', secret: false, pattern: '/^AC[0-9a-f]{32}$/i'),
                    new Field('auth_token', 'Auth token'),
                    new Field('sender', 'Sender name or number', 'The name or number people see', secret: false),
                ],
                [
                    'Sign in to Twilio. The account SID and token are on the first page.',
                    'Register your sender name for Australia before sending to members.',
                    'Paste the details here, save, then press Test.',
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
                [
                    'Sign in to Expo with the company account and open Access tokens.',
                    'Make a token named Social Real Estate alerts, and turn on Enhanced push security for the project.',
                    'Paste it here, save, then press Test.',
                ],
                fn (array $keys): TestResult => $this->read(
                    $this->http()->withToken($keys['access_token'])->post('https://exp.host/--/api/v2/push/getReceipts', ['ids' => ['00000000-0000-0000-0000-000000000000']]),
                    'Expo accepted the token.',
                ),
            ),
            new Service(
                'cloudflare-r2', 'Cloudflare R2', 'Files', 'Stores listing photos and videos, apart from hosting.',
                [
                    new Field('account_id', 'Account ID', secret: false, pattern: '/^[0-9a-f]{32}$/i'),
                    new Field('bucket', 'Bucket name', secret: false, pattern: '/^[a-z0-9][a-z0-9-]{1,61}[a-z0-9]$/'),
                    new Field('access_key_id', 'Access key ID'),
                    new Field('secret_access_key', 'Secret access key'),
                ],
                [
                    'Sign in to Cloudflare, open R2 and create a bucket for photos.',
                    'Open Manage API tokens and create a token for this bucket only.',
                    'Paste the details here, save, then press Test.',
                ],
                $this->testR2(...),
            ),
            new Service(
                'abn-lookup', 'ABN Lookup', 'Checks', 'Checks a business with the government register.',
                [new Field('guid', 'Your GUID', 'Sent to you by ABN Lookup', pattern: '/^[0-9a-f-]{36}$/i')],
                [
                    'Register for web services on the ABN Lookup website. It is free.',
                    'Wait for the email with your GUID.',
                    'Paste it here, save, then press Test.',
                ],
                $this->testAbnLookup(...),
            ),
            new Service(
                'anthropic', 'AI assistant (Anthropic)', 'AI', 'Powers Ask SRE and Draft with AI.',
                [new Field('api_key', 'API key', 'Starts with sk-ant-', pattern: '/^sk-ant-\S+$/')],
                [
                    'Sign in to the Claude Console and open API keys.',
                    'Create a key for this platform and set a monthly spend limit.',
                    'Paste it here, save, then press Test.',
                ],
                fn (array $keys): TestResult => $this->read(
                    $this->http()->withHeaders(['x-api-key' => $keys['api_key'], 'anthropic-version' => '2023-06-01'])
                        ->get('https://api.anthropic.com/v1/models', ['limit' => 1]),
                    'Anthropic accepted the key.',
                ),
            ),
            new Service(
                'eagle', 'Eagle CRM (MRI)', 'Listings', 'Compares each agency\'s homes with Eagle every night. Listings come by file without it.',
                [new Field('client_id', 'Client ID', secret: false), new Field('client_secret', 'Client secret')],
                [
                    'Sign MRI\'s data access agreement and ask for Partner API access.',
                    'Copy the client ID and client secret that MRI gives you.',
                    'Paste both here, save, then press Test.',
                    'In CRM feeds, add each agency\'s Eagle account number.',
                ],
                fn (array $keys): TestResult => $this->read(
                    $this->http()->withBasicAuth($keys['client_id'], $keys['client_secret'])->post('https://www.eagleagent.com.au/api/v3/partner_graphql/token'),
                    'Eagle accepted these details.',
                ),
            ),
            new Service(
                'openstreetmap', 'OpenStreetMap', 'Maps', 'A free map with no key, served by OpenFreeMap.', [],
                ['There is nothing to enter. Press Add, then Test, then switch it on.', 'It is free, also for business, but nobody promises it will always be up. For a busy launch, use MapTiler or Google Maps.'],
                fn (): TestResult => $this->read($this->http()->get('https://tiles.openfreemap.org/styles/liberty'), 'The map is there.'), onlyOne: true,
            ),
            new Service(
                'google-maps', 'Google Maps', 'Maps', 'The Google map people know. Google charges for each view above its free amount.',
                [new Field('api_key', 'API key', 'Starts with AIza', pattern: '/^AIza[\w-]{30,}$/')],
                [
                    'In Google Cloud, make a project, add billing and turn on the Map Tiles API.',
                    'Create an API key. Allow only the Map Tiles API and only your own website.',
                    'Set a daily limit, so a mistake can never become a large bill.',
                    'Paste the key here, save, then press Test.',
                ],
                fn (array $keys): TestResult => $this->read(Maps::ask($keys['api_key']), 'Google accepted the key.'), onlyOne: true,
            ),
            new Service(
                'maptiler', 'MapTiler', 'Maps', 'OpenStreetMap data with a paid promise of service.',
                [new Field('api_key', 'API key', pattern: '/^[A-Za-z0-9]{10,40}$/'), new Field('style', 'Map style', 'Such as streets-v2', secret: false, pattern: '/^[A-Za-z0-9-]{3,60}$/')],
                [
                    'Sign in to MapTiler and open API keys.',
                    'Create a key and allow only your own website, because visitors can see it.',
                    'Open Maps, choose a style, and copy its name, such as streets-v2.',
                    'Paste both here, save, then press Test.',
                ],
                fn (array $keys): TestResult => $this->read($this->http()->withHeaders(['Origin' => url('/'), 'Referer' => url('/')])->get("https://api.maptiler.com/maps/{$keys['style']}/style.json", ['key' => $keys['api_key']]), 'MapTiler accepted the key.'), onlyOne: true,
            ),
            new Service(
                'other-map', 'Another map', 'Maps', 'Any map provider that gives a MapLibre style address.',
                [new Field('style', 'Style address', 'Starts with https:// and gives a style.json', secret: false, pattern: '#^https://[a-z0-9.-]+\.[a-z]{2,}/\S+$#i')],
                ['Copy the style address from your map provider.', 'Paste it here, save, then press Test.'],
                fn (array $keys): TestResult => ($answer = $this->http()->get($keys['style']))->successful() && ! isset($answer['layers']) ? new TestResult(false, 'This address does not give a map style.') : $this->read($answer, 'The map style is there.'), onlyOne: true,
            ),
            new Service(
                'gnaf', 'Addresses (G-NAF Core)', 'Australian data', 'Every address in Australia with its place on the map, from the official file by Geoscape.',
                [new Field('address', 'Download address', 'A .zip or .psv file', secret: false, pattern: self::OFFICIAL), new Field('states', 'States', 'Such as VIC, or VIC,NSW. Fewer states load faster.', secret: false, pattern: '/^(VIC|NSW|QLD|WA|SA|TAS|ACT|NT)(,(VIC|NSW|QLD|WA|SA|TAS|ACT|NT))*$/')],
                [
                    'Open G-NAF Core on the Geoscape website and copy the address of the newest file.',
                    'Paste it here and choose your states. Save, press Test, then switch it on.',
                    'Loading runs in the background. The result shows on this page.',
                    'A few times a year there is a newer file. Paste the new address and switch it on again.',
                    'The licence needs the credit line we show, and does not allow using the addresses to send mail.',
                ],
                fn (array $keys): TestResult => $this->file($keys['address']),
            ),
            new Service(
                'school-zones', 'School zones (Victoria)', 'Australian data', 'The zones of Victorian government schools, from the Department of Education.',
                [new Field('address', 'Download address', 'The .zip from data.vic.gov.au', secret: false, pattern: self::OFFICIAL), new Field('year', 'School year', 'Such as 2027', secret: false, pattern: '/^20\d\d$/')],
                [
                    'Open discover.data.vic.gov.au and search for "School Zones". Choose the newest year.',
                    'Copy the address of the zip file, and paste it here with its year.',
                    'Save, press Test, then switch it on. The result shows on this page.',
                    'Do this once a year, when the next year comes out.',
                ],
                fn (array $keys): TestResult => $this->file($keys['address']),
            ),
            new Service('whatsapp', 'WhatsApp', 'Messages', 'Alerts and chat on WhatsApp.', planned: 'Sprint 11'),
            new Service(
                'xero', 'Xero', 'Payments', 'Sends invoices, payments and refunds to your books, every 15 minutes.',
                [
                    new Field('client_id', 'Client ID', secret: false), new Field('client_secret', 'Client secret'),
                    new Field('sales_code', 'Sales account code', 'Such as 200, from your chart of accounts', secret: false, pattern: '/^[A-Za-z0-9.-]{1,10}$/'),
                    new Field('bank_code', 'Account code for Stripe money', 'An account that can take payments', secret: false, pattern: '/^[A-Za-z0-9.-]{1,10}$/'),
                ],
                [
                    'Sign in to the Xero developer site, press New app and choose Custom connection. Xero charges a monthly fee for it.',
                    'Tick these scopes: accounting.invoices, accounting.payments and accounting.contacts.',
                    'Your Xero owner gets an email and approves the connection.',
                    'In Xero, make a bank account for Stripe money, and turn on payments for it. Copy its code.',
                    'Paste everything here, save, then press Test.',
                ],
                $this->testXero(...),
            ),
            new Service(
                'soldly', 'Soldly', 'CRM', 'Agencies and agents connect Soldly with one button.',
                [
                    new Field('address', 'Address of Soldly', 'Such as https://soldsolo.com.au', secret: false, pattern: '#^https://([a-z0-9-]+\.)*(soldly|soldsolo)\.com\.au/?$#'),
                    new Field('client_id', 'Client ID', secret: false), new Field('client_secret', 'Client secret'), new Field('webhook_secret', 'Webhook secret'),
                ],
                [
                    'Ask the Soldly team to add Social Real Estate as an app.',
                    'Give them this return address: '.url('/crm/soldly/back'),
                    'And this address for news: '.url('/soldly/news'),
                    'Paste what they give you here, save, then press Test.',
                    'Switch it on, then turn on "Connect Soldly with one button" under Modules and switches.',
                ],
                $this->testSoldly(...),
            ),
            new Service('calendars', 'Google, Outlook and Apple calendars', 'Visits', 'Adds visits to calendars.', planned: 'Sprint 10'),
            new Service('zoom', 'Zoom', 'Visits', 'Video visits and meetings.', planned: 'Sprint 11'),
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
