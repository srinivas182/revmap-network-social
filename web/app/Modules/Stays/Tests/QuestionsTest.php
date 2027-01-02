<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Assistant\Contracts\Writer;
use App\Modules\Messages\LetterMail;
use App\Modules\People\Contracts\Memberships;
use App\Modules\Stays\Stay;
use App\Modules\Stays\StayAnswers;
use App\Modules\Stays\StayQuestion;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-01-02 10:00', 'Australia/Sydney'));
    Mail::fake();
    app(Features::class)->change('module.stays', Audience::Everyone, 'test');
    app(Features::class)->change('assistant.ask', Audience::Everyone, 'test');
    $this->emily = User::factory()->create(['name' => 'Emily Stone']);
    app(Memberships::class)->join($this->emily, Role::Host);
    $this->stay = Stay::query()->create(['user_id' => $this->emily->id, 'slug' => 'cliff', 'status' => 'live', 'live_at' => '2026-12-01', 'title' => 'Cliff house', 'kind' => 'House', 'street_number' => '12', 'street' => 'Secret Street', 'suburb' => 'Torquay', 'state' => 'VIC', 'postcode' => '3228', 'guests' => 8, 'bedrooms' => 3, 'beds' => 5, 'features' => ['Pool', 'Wifi'], 'prices' => ['1' => 300], 'arrive' => '15:00', 'leave' => '10:00']);
    $this->written = null;
    $this->sent = [];
    $this->mock(Writer::class, function ($writer): void {
        $writer->shouldReceive('isReady')->andReturnUsing(fn (): bool => $this->written !== null);
        $writer->shouldReceive('write')->andReturnUsing(function (string $rules, string $facts): ?array {
            $this->sent[] = $rules."\n".$facts;

            return ['text' => $this->written, 'in' => 1000, 'out' => 100];
        });
    });
    $this->ask = fn (string $question): array => $this->postJson('/assistant/ask', ['question' => $question, 'stay' => $this->stay->id])->assertOk()->json();
});

it('answers from the page, and sends what it does not know to the owner and never to SRE', function (): void {
    $this->stay->update(['features' => ['Beach access', 'Wifi', 'Free parking'], 'arrive' => '15:00', 'bond' => 400, 'about' => 'A house on the cliff.']);
    expect(($this->ask)('Is there wifi?')['text'])->toBe('Yes. The page says: Wifi.')->and(($this->ask)('What time is check-in?')['text'])->toContain('3:00 pm')->and(($this->ask)('Is there parking?')['text'])->toContain('free parking')->and(($this->ask)('How much is the bond?')['text'])->toContain('$400');

    $far = ($this->ask)('How far to the beach is it from this property');
    expect($far['text'])->toBe('The page says: Beach access. It does not say how far it is. Emily can tell you.')->and($far['steps'])->toBe([['kind' => 'owner', 'label' => 'Ask Emily, the owner']])->and($far['call'])->toBeNull();

    $this->stay->update(['features' => ['Wifi']]);
    $none = ($this->ask)('How far is the beach?');
    expect($none['state'])->toBe('unknown')->and($none['text'])->toBe('The page does not say. The owner can tell you.')->and($none['steps'][0]['kind'])->toBe('owner');

    $this->actingAs($this->emily)->put("/host/stays/{$this->stay->id}", ['distances' => ['Beach' => ' 5 minutes on foot. ', 'Shops' => '']])->assertSessionHasNoErrors();
    expect($this->stay->refresh()->distances)->toBe(['Beach' => '5 minutes on foot'])->and(($this->ask)('How far to the beach is it from this property')['text'])->toBe('Beach: 5 minutes on foot. Emily says so.');
    $this->put("/host/stays/{$this->stay->id}", ['distances' => ['Moon' => 'far']])->assertSessionHasErrors();
});

it('lets AI speak of the town, with the owner one press away, and never sends the street', function (): void {
    app(Features::class)->change('assistant.anything', Audience::Everyone, 'test');
    $this->stay->update(['features' => ['Wifi']]);
    $this->written = 'Torquay is a town on the surf coast, with several beaches. [G] The page does not give the distance from the home.';
    $answer = ($this->ask)('How far is the beach?');
    expect($answer['state'])->toBe('answered')->and($answer['text'])->toContain('surf coast')->and($answer['steps'][0]['kind'])->toBe('owner')->and($this->sent[0])->toContain('Town: Torquay VIC')->toContain('Never give a distance')->not->toContain('Secret Street');
    $this->written = 'UNKNOWN';
    expect(($this->ask)('Which colour is the front door?')['steps'][0]['label'])->toBe('Ask Emily, the owner');
});

it('says what SRE is not', function (string $question): void {
    $answer = ($this->ask)($question);
    expect($answer['text'])->toBe(StayAnswers::ROLE)->and($answer['text'])->toContain('000')->and($answer['steps'][0]['kind'])->toBe('owner');
})->with(['Is this place insured by SRE?', 'Can I trust the owner?', 'Who is responsible if I get injured?', 'Is this a scam?', 'Who is the owner?']);

it('takes a question to the owner, and the answer helps the next person', function (): void {
    $this->postJson("/stays/{$this->stay->id}/ask", ['words' => 'Is the garden closed for a dog?'])->assertJsonValidationErrors(['name', 'email']);
    $ask = ['words' => 'Is the garden closed for a dog?', 'name' => 'Sam Visitor', 'email' => 'Sam@example.test'];
    $this->postJson("/stays/{$this->stay->id}/ask", [...$ask, 'company_url' => 'x'])->assertOk();
    expect(StayQuestion::query()->count())->toBe(0);
    $this->postJson("/stays/{$this->stay->id}/ask", $ask)->assertOk();
    $this->postJson("/stays/{$this->stay->id}/ask", $ask)->assertOk();
    $one = StayQuestion::query()->sole();
    expect(DB::table('alerts')->where('user_id', $this->emily->id)->pluck('title')->all())->toBe(['Sam asks about Cliff house'])->and(DB::table('threads')->count())->toBe(0);

    // The owner reads the first name, and never the email.
    $page = $this->actingAs($this->emily)->get('/host/questions')->assertOk()->assertInertia(fn ($page) => $page->component('stays/questions')->where('questions.0.name', 'Sam'));
    expect($page->getContent())->not->toContain('sam@example.test');
    $this->postJson("/stays/{$this->stay->id}/ask", ['words' => 'My own question'])->assertStatus(422);

    $other = User::factory()->create();
    app(Memberships::class)->join($other, Role::Host);
    $this->actingAs($other)->post("/host/questions/{$one->id}", ['answer' => 'Not mine', 'isOpen' => true])->assertNotFound();
    $this->actingAs($this->emily)->post("/host/questions/{$one->id}", ['answer' => 'Yes, there is a fence all around.', 'isOpen' => true])->assertSessionHasNoErrors();
    Mail::assertQueued(LetterMail::class, fn (LetterMail $mail): bool => $mail->hasTo('sam@example.test'));

    $this->app['auth']->forgetGuards();
    $open = $this->get('/stays/cliff')->assertOk()->assertInertia(fn ($page) => $page->where('questions.0.answer', 'Yes, there is a fence all around.'));
    expect($open->getContent())->not->toContain('Sam Visitor')->not->toContain('&quot;Sam&quot;')->and(($this->ask)('Is the garden closed for my dog?')['text'])->toBe('Emily answered this before: Yes, there is a fence all around.');

    $this->actingAs($this->emily)->post("/host/questions/{$one->id}", ['answer' => 'Yes, a fence.', 'isOpen' => false]);
    Mail::assertQueuedCount(1 + Mail::queued(LetterMail::class, fn (LetterMail $mail): bool => ! $mail->hasTo('sam@example.test'))->count());
    $this->get('/stays/cliff')->assertInertia(fn ($page) => $page->has('questions', 0));
});

it('reminds the owner once after a day, and stops at five', function (): void {
    $this->actingAs($mia = User::factory()->create(['name' => 'Mia Guest']));
    foreach (range(1, 5) as $at) {
        $this->postJson("/stays/{$this->stay->id}/ask", ['words' => "Question number {$at}"])->assertOk();
    }
    $this->postJson("/stays/{$this->stay->id}/ask", ['words' => 'Question number 6'])->assertJsonValidationErrors('words');
    $this->actingAs($this->emily)->delete('/host/questions/'.StayQuestion::query()->latest('id')->value('id'))->assertSessionHasNoErrors();
    $this->travel(25)->hours();
    $this->artisan('stays:trips')->assertSuccessful();
    $this->artisan('stays:trips');
    expect(DB::table('alerts')->where(['user_id' => $this->emily->id, 'title' => 'Mia still waits for your answer'])->count())->toBe(4);
    $this->post('/host/questions/'.StayQuestion::query()->oldest('id')->value('id'), ['answer' => 'Yes.', 'isOpen' => false]);
    expect(DB::table('alerts')->where('user_id', $mia->id)->value('title'))->toBe('Emily answered you');
});
