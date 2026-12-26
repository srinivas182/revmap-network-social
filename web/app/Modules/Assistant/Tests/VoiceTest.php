<?php

declare(strict_types=1);

namespace App\Modules\Assistant\Tests;

use App\Models\User;
use App\Modules\Assistant\OpenAiListener;
use App\Modules\Assistant\Voice;
use App\Modules\Integrations\Contracts\Credentials;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Settings\Settings;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    foreach (['assistant.ask', 'assistant.voice', 'site.public'] as $one) {
        app(Features::class)->change($one, Audience::Everyone, 'test');
    }

    $this->key = 'sk-proj-test';
    $this->mock(Credentials::class, fn ($mock) => $mock->shouldReceive('for')->andReturnUsing(fn (string $service): ?array => $service === 'openai' && $this->key !== null ? ['api_key' => $this->key] : null));
    // The first bytes of a real webm file.
    $this->sound = fn (string $bytes = "\x1A\x45\xDF\xA3\x9F\x42\x86\x81\x01\x42\xF7\x81\x01\x42\xF2\x81\x04\x42\xF3\x81\x08\x42\x82\x84webm\x42\x87\x81\x04\x42\x85\x81\x02") => new UploadedFile(tap((string) tempnam(sys_get_temp_dir(), 'snd'), fn (string $path) => file_put_contents($path, $bytes)), 'sound', null, null, true);
    $this->hear = fn (array $with = []) => $this->post('/assistant/hear', ['sound' => ($this->sound)(), 'seconds' => 4, ...$with], ['Accept' => 'application/json']);
});

it('gives the words back, keeps no sound, and counts only the time', function (): void {
    Http::fake(['api.openai.com/*' => Http::response(['text' => " What tasks are\n due today? ", 'usage' => ['type' => 'duration', 'seconds' => 6]])]);
    ($this->hear)()->assertOk()->assertExactJson(['words' => 'What tasks are due today?']);
    Http::assertSent(function (Request $request): bool {
        $parts = collect($request->data());

        return $request->url() === 'https://api.openai.com/v1/audio/transcriptions' && $request->hasHeader('Authorization', 'Bearer sk-proj-test') && $request->isMultipart()
            && $parts->firstWhere('name', 'model')['contents'] === 'gpt-transcribe' && $parts->firstWhere('name', 'file')['filename'] === 'sound.webm'
            && $parts->where('name', 'languages[]')->pluck('contents')->all() === ['en'] && $parts->where('name', 'keywords[]')->pluck('contents')->contains('open home');
    });
    expect((array) DB::table('ai_voice_days')->sole())->toMatchArray(['uses' => 1, 'seconds' => 6])->and(app(Voice::class)->month()['cents'])->toBe(0.045);
    // Hearing asks nothing and does nothing.
    expect(DB::table('ai_answers')->count())->toBe(0);
});

it('says so when it heard nothing, or when nobody answered', function (): void {
    Http::fake(['api.openai.com/*' => Http::sequence()->push(['text' => ''])->push([], 500)]);
    ($this->hear)()->assertJsonValidationErrors(['sound' => 'We heard no words']);
    ($this->hear)()->assertJsonValidationErrors(['sound' => 'We could not hear you just now']);
});

it('refuses a file that is no sound, and one that is too long', function (): void {
    Http::fake();
    ($this->hear)(['sound' => ($this->sound)('<?php echo 1;')])->assertJsonValidationErrors(['sound' => 'We cannot read this sound']);
    ($this->hear)(['sound' => UploadedFile::fake()->create('sound', 1200)])->assertJsonValidationErrors('sound');
    ($this->hear)(['seconds' => 90])->assertJsonValidationErrors('seconds');
    Http::assertNothingSent();
});

it('has no microphone without a key, without the switch, or over the monthly limit', function (): void {
    Http::fake();
    $has = fn (): bool => $this->get('/')->viewData('page')['props']['assistantVoice'];
    expect($has())->toBeTrue();
    DB::table('ai_voice_days')->insert(['day' => now('Australia/Melbourne')->toDateString(), 'uses' => 9, 'seconds' => 60 * 5000]);
    Cache::flush();
    expect($has())->toBeFalse();
    ($this->hear)()->assertNotFound();
    DB::table('ai_voice_days')->delete();
    Cache::flush();
    $this->key = null;
    expect($has())->toBeFalse();
    ($this->hear)()->assertNotFound();
    $this->key = 'sk-proj-test';
    app(Features::class)->change('assistant.voice', Audience::Off, 'test');
    ($this->hear)()->assertNotFound();
    Http::assertNothingSent();
});

it('stops someone who sends sound after sound', function (): void {
    Http::fake(['api.openai.com/*' => Http::response(['text' => 'Hello'])]);
    $this->actingAs(User::factory()->create());

    for ($at = 0; $at < 8; $at++) {
        ($this->hear)()->assertOk();
    }

    ($this->hear)()->assertTooManyRequests();
});

it('uses the Australian address only when HQ says so', function (): void {
    expect(OpenAiListener::address(app(Settings::class)))->toBe('https://api.openai.com');
    app(Settings::class)->set('assistant.voice-australia', true, 'test');
    expect(OpenAiListener::address(app(Settings::class)))->toBe('https://au.api.openai.com');
});

it('lets only our own pages use the microphone', function (): void {
    expect($this->get('/')->headers->get('Permissions-Policy'))->toContain('microphone=(self)');
});
