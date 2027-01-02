<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Assistant\Contracts\AiDesk;
use App\Modules\Assistant\Contracts\Task;
use App\Modules\Files\Contracts\FileStore;
use App\Modules\Listings\Contracts\HomesToPublish;
use App\Modules\Listings\Listing;
use App\Modules\Listings\NamePhotos;
use App\Modules\Listings\PhotoRooms;
use App\Modules\People\People;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->mia = User::factory()->create();
    $this->mia->forceFill(['last_role' => (string) app(People::class)->add($this->mia, Role::Agent, null, 'active')->id])->save();
    $this->home = Listing::query()->create(['agent_id' => $this->mia->id, 'kind' => 'residential', 'category' => 'House', 'street_number' => '12', 'street' => 'Sample Street', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'beds' => 4, 'baths' => 2, 'land_m2' => 600, 'price' => 865000]);
    $this->photo = fn (string $key, array $with = []) => $this->home->media()->create(['kind' => 'photo', 'source' => 'x', 'source_key' => str_repeat($key, 64), 'status' => 'ready', 'position' => ord($key), 'place' => 'a', 'path' => "p/{$key}", ...$with]);
});

it('names the rooms, keeps what a person chose, and refuses an answer that does not fit', function (): void {
    [$a, $b, $c] = [($this->photo)('a'), ($this->photo)('b', ['room' => 'Pool']), ($this->photo)('c')];
    $this->mock(FileStore::class)->shouldReceive('get')->andReturnUsing(fn (string $place, string $path): string => $path);
    $answers = ['Sure! [{"room":"Kitchen","words":"Stone bench <b>and</b> a window."}]', 'Here: [{"room":"Kitchen","words":"Stone bench <b>and</b> a window."},{"room":"Ballroom","words":"x"}]'];
    $this->mock(AiDesk::class)->shouldReceive('free')->twice()->andReturnUsing(function (Task $task, string $rules, string $facts, int $words, array $pictures) use (&$answers): string {
        // Only the two that have no name yet, and nothing about the home.
        expect($task)->toBe(Task::PhotoRooms)->and($pictures)->toBe(['p/a-s.webp', 'p/c-s.webp'])->and($rules.$facts)->not->toContain('Sample');

        return (string) array_shift($answers);
    });
    $rooms = app(PhotoRooms::class);
    expect($rooms->name($this->home))->toBe(0)->and($a->refresh()->room)->toBeNull();
    expect($rooms->name($this->home))->toBe(1)->and($a->refresh()->room)->toBe('Kitchen')->and($a->by_ai)->toBeTrue()->and($a->hint)->toBe('Stone bench and a window.')->and($a->caption)->toBeNull()
        ->and($b->refresh()->room)->toBe('Pool')->and($c->refresh()->room)->toBeNull();
});

it('lets the agent change the room and write about a photo, and shows no hint to others', function (): void {
    $one = ($this->photo)('a', ['room' => 'Kitchen', 'by_ai' => true, 'hint' => 'A bench.']);
    $at = "/listings/{$this->home->id}/photos/{$one->id}";
    $this->actingAs($this->mia)->get("/listings/{$this->home->id}/edit?step=photos")->assertInertia(fn ($page) => $page->where('listing.media.0.hint', 'A bench.')->where('listing.media.0.byAi', true));
    $this->put($at, ['room' => 'Laundry'])->assertSessionHasNoErrors();
    expect($one->refresh()->only(['room', 'by_ai', 'caption']))->toBe(['room' => 'Laundry', 'by_ai' => false, 'caption' => null]);
    $this->put($at, ['caption' => 'New taps'])->assertSessionHasNoErrors();
    $view = $one->refresh()->toView(app(FileStore::class));
    expect($view['words'])->toBe('Laundry. New taps')->and($view)->not->toHaveKeys(['hint', 'byAi']);
    $this->put($at, ['room' => 'Ballroom'])->assertSessionHasErrors('room');
    $this->put($at, ['caption' => str_repeat('a', 401)])->assertSessionHasErrors('caption');
    $this->actingAs(User::factory()->create())->put($at, ['room' => 'Pool'])->assertNotFound();
});

it('asks AI once after a whole lot of photos, and never while the switch is off', function (): void {
    Storage::fake('local');
    Storage::fake('media');
    Queue::fake([NamePhotos::class]);
    $send = fn (int $wide) => $this->actingAs($this->mia)->post("/listings/{$this->home->id}/photos", ['photos' => [UploadedFile::fake()->image('a.jpg', $wide, 1200), UploadedFile::fake()->image('b.jpg', $wide + 1, 1200)]])->assertSessionHasNoErrors();
    $send(1700);
    Queue::assertNothingPushed();
    app(Features::class)->change('listings.photo-rooms', Audience::Everyone, 'test');
    $send(1800);
    Queue::assertPushed(NamePhotos::class);
});

it('leads straight to the first thing that is missing', function (): void {
    $this->home->update(['headline' => null]);
    foreach (['a', 'b', 'c', 'd'] as $key) {
        ($this->photo)($key);
    }
    $step = fn (): string => app(HomesToPublish::class)->waiting($this->mia, app(CurrentRole::class)->get(), [$this->home->id])[0]['step'];
    $this->actingAs($this->mia)->get('/dashboard');
    expect($step())->toBe('words');
    $this->home->media()->limit(1)->delete();
    expect($step())->toBe('photos');
    // Saved there, it goes on with the red marks.
    $this->put("/listings/{$this->home->id}", ['headline' => 'A home', 'go' => 'words', 'need' => true])->assertRedirect("/listings/{$this->home->id}/edit?step=words&need=1");
});
