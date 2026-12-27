<?php

declare(strict_types=1);

use App\Modules\Integrations\Integration;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Modules\Messages\LetterMail;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

it('sends through Brevo once Admin switches it on', function (): void {
    config(['mail.default' => 'platform']);
    Http::fake(['api.brevo.com/*' => Http::response(['messageId' => 'x'], 201)]);
    Integration::query()->create(['service' => 'brevo', 'credentials' => ['api_key' => 'xkeysib-test'], 'is_on' => true]);

    app(Messenger::class)->email('mia@example.test', new Letter('Hello', 'Welcome', 'Mia', ['One <b>line</b>.'], code: '123456'));

    Http::assertSent(fn ($request): bool => $request['to'][0]['email'] === 'mia@example.test' && str_contains($request['htmlContent'], '123456') && ! str_contains($request['htmlContent'], '<b>line'));
    $row = DB::table('message_log')->sole();
    expect($row->sent_to)->toBe('m***@example.test')->and($row->status)->toBe('sent')->and(json_encode($row))->not->toContain('123456');
});

it('tells Brevo where an answer goes, what is attached, and how to stop', function (): void {
    config(['mail.default' => 'platform']);
    Http::fake(['api.brevo.com/*' => Http::response(['messageId' => 'x'], 201)]);
    Integration::query()->create(['service' => 'brevo', 'credentials' => ['api_key' => 'xkeysib-test'], 'is_on' => true]);
    $house = ['from' => 'Noah at Coast Realty', 'company' => 'Coast Realty', 'abn' => null, 'logo' => null, 'colour' => '#0d6efd', 'own' => null, 'stopNow' => 'https://sre.test/stop', 'pixel' => null];

    app(Messenger::class)->email('mia@example.test', new Letter('Hello', 'Welcome', 'Mia', ['One.'], replyTo: 'noah@example.test', calendar: ['text' => 'BEGIN:VCALENDAR', 'method' => 'REQUEST'], house: $house));

    Http::assertSent(fn ($request): bool => $request['replyTo']['email'] === 'noah@example.test' && $request['sender']['name'] === 'Noah at Coast Realty' && $request['headers']['List-Unsubscribe'] === '<https://sre.test/stop>' && base64_decode($request['attachment'][0]['content']) === 'BEGIN:VCALENDAR');
});

it('puts emails of made-up people in the mailbox of the test server, and never sends them out', function (): void {
    config(['mail.default' => 'platform', 'app.env' => 'staging', 'mail.server_mailer' => 'log']);
    Http::fake(['api.brevo.com/*' => Http::response(['messageId' => 'x'], 201)]);
    Integration::query()->create(['service' => 'brevo', 'credentials' => ['api_key' => 'xkeysib-test'], 'is_on' => true]);

    app(Messenger::class)->email('agent@sample.test', new Letter('Hello', 'Welcome', 'Mia', []));
    Http::assertNothingSent();
    expect(DB::table('message_log')->where('status', 'sent')->count())->toBe(1);
    app(Messenger::class)->email('tester@mayura.com.au', new Letter('Hello', 'Welcome', 'Mia', []));
    Http::assertSentCount(1);
});

it('keeps the words encrypted while they wait', function (): void {
    expect(new LetterMail(new Letter('a', 'b', 'c', [])))->toBeInstanceOf(ShouldBeEncrypted::class);
});

it('records a failure', function (): void {
    config(['mail.default' => 'platform']);
    Http::fake(['api.brevo.com/*' => Http::response([], 401)]);
    Integration::query()->create(['service' => 'brevo', 'credentials' => ['api_key' => 'x'], 'is_on' => true]);

    expect(fn () => app(Messenger::class)->email('mia@example.test', new Letter('Hello', 'Welcome', 'Mia', [])))->toThrow(Exception::class);
    expect(DB::table('message_log')->value('status'))->toBe('failed');
});
