<?php

declare(strict_types=1);

namespace App\Modules\Integrations;

use Aws\Exception\AwsException;
use Aws\S3\S3Client;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Every outside service the platform knows. To add one, add an entry here.
 * Test addresses are fixed in code, so a form can never point them elsewhere.
 */
final class Catalogue
{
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
                        ->post(($keys['mode'] === 'Live' ? 'https://api.airwallex.com' : 'https://api-demo.airwallex.com').'/api/v1/authentication/login'),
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
            new Service('opensearch', 'OpenSearch', 'Search', 'Fast search and map.', planned: 'Sprint 5'),
            new Service('maps', 'Maps and addresses', 'Search', 'Address lookup, map and directions.', planned: 'Sprint 5'),
            new Service('xero', 'Xero', 'Payments', 'Sends invoices to your accounts.', planned: 'Sprint 7'),
            new Service('calendars', 'Google, Outlook and Apple calendars', 'Visits', 'Adds visits to calendars.', planned: 'Sprint 10'),
            new Service('zoom', 'Zoom', 'Visits', 'Video visits and meetings.', planned: 'Sprint 11'),
        ];

        return array_combine(array_column($services, 'key'), $services);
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
