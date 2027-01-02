<?php

declare(strict_types=1);

namespace App\Modules\Files\Tests;

use App\Models\User;
use App\Modules\Files\FarStores;
use App\Modules\Files\Goodbye;
use App\Modules\Files\Stores;
use App\Modules\Files\StoreState;
use App\Modules\People\People;
use App\Platform\Http\Middleware\EnsureRecentSignIn;
use App\Platform\Roles\Role;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use RuntimeException;

beforeEach(function (): void {
    $this->root = storage_path('framework/testing/store-'.bin2hex(random_bytes(4)));
    $disk = fn (string $name): array => ['driver' => 'kept', 'store' => $name, 'root' => "{$this->root}/here/{$name}", 'throw' => true];
    config(['filesystems.disks.media' => $disk('media'), 'filesystems.disks.local' => $disk('local')]);
    Storage::forgetDisk(['media', 'local']);

    // A second folder plays the store.
    $this->stores = new class($this->root) implements Stores
    {
        public bool $on = true;

        public bool $broken = false;

        public bool $refuses = false;

        public function __construct(private readonly string $root) {}

        public function isOn(): bool
        {
            return $this->on;
        }

        public function disk(string $name): ?FilesystemAdapter
        {
            throw_if($this->broken, RuntimeException::class, 'secret-key-in-the-words');
            $root = "{$this->root}/far/{$name}";
            $plain = $this->refuses ? new class($root) extends LocalFilesystemAdapter
            {
                public function delete(string $path): void
                {
                    throw new RuntimeException('no');
                }

                public function deleteDirectory(string $prefix): void
                {
                    throw new RuntimeException('no');
                }
            } : new LocalFilesystemAdapter($root);

            return new FilesystemAdapter(new Filesystem($plain), $plain, ['throw' => true]);
        }
    };
    app()->instance(Stores::class, $this->stores);
    $this->far = fn (string $name): FilesystemAdapter => $this->stores->disk($name);
    $this->isHere = fn (string $name, string $path): bool => is_file("{$this->root}/here/{$name}/{$path}");
    $this->old = fn (string $name, string $path) => touch("{$this->root}/here/{$name}/{$path}", now()->subDays(30)->getTimestamp());
    $this->hq = User::factory()->create(['is_staff' => true]);
    app(People::class)->add($this->hq, Role::Admin, null, 'active');
});

afterEach(fn () => File::deleteDirectory($this->root));

it('saves here first, copies every file, and opens the same one from the store later', function (): void {
    Storage::disk('media')->put('listings/a-m.webp', 'photo');
    Storage::disk('local')->put('papers/x', 'locked');
    Storage::disk('local')->put('listing-uploads/short', 'only for a minute');
    expect(($this->far)('media')->allFiles())->toBe([]);

    $this->artisan('files:store')->assertSuccessful();
    expect(($this->far)('media')->get('listings/a-m.webp'))->toBe('photo')->and(($this->far)('local')->allFiles())->toBe(['papers/x'])
        ->and(StoreState::of('local')->only(['files', 'copied', 'freed', 'wants']))->toBe(['files' => 1, 'copied' => 1, 'freed' => 0, 'wants' => null])->and(StoreState::of('media')->done_at)->not->toBeNull();

    // A new one goes at the next start.
    Storage::disk('media')->put('listings/b-m.webp', 'second');
    $this->artisan('files:store');
    expect(($this->far)('media')->exists('listings/b-m.webp'))->toBeTrue();

    // Gone from the server, and it still opens, is counted and can be copied.
    unlink("{$this->root}/here/local/papers/x");
    expect(Storage::disk('local')->get('papers/x'))->toBe('locked')->and(Storage::disk('local')->exists('papers/x'))->toBeTrue()->and(Storage::disk('local')->size('papers/x'))->toBe(6)->and(Storage::disk('local')->allFiles('papers'))->toBe(['papers/x']);
    Storage::disk('local')->copy('papers/x', 'papers/y');
    expect(($this->isHere)('local', 'papers/y'))->toBeTrue();
});

it('makes room only for old files that are the same in the store, and brings them back', function (): void {
    $this->withoutMiddleware(EnsureRecentSignIn::class);
    Storage::disk('media')->put('listings/old-m.webp', 'old photo');
    Storage::disk('media')->put('listings/new-m.webp', 'new photo');
    Storage::disk('media')->put('listings/bad-m.webp', 'good words');
    ($this->old)('media', 'listings/old-m.webp');
    ($this->old)('media', 'listings/bad-m.webp');
    $this->actingAs($this->hq)->postJson('/admin/files/store', ['what' => 'free'])->assertJsonValidationErrorFor('store');
    $this->artisan('files:store');
    // The same size, and other bytes: it must never leave this server.
    ($this->far)('media')->put('listings/bad-m.webp', 'evil words');

    $this->postJson('/admin/files/store', ['what' => 'free'])->assertRedirect();
    $this->getJson('/admin/files/store')->assertJsonPath('stores.0.wants', 'free');
    $this->artisan('files:store');
    expect(($this->isHere)('media', 'listings/old-m.webp'))->toBeFalse()->and(($this->isHere)('media', 'listings/new-m.webp'))->toBeTrue()->and(($this->isHere)('media', 'listings/bad-m.webp'))->toBeTrue();
    $this->getJson('/admin/files/store')->assertJsonPath('stores.0.freed', 1)->assertJsonPath('stores.0.wants', null);
    $this->get('/media/s/listings/old-m.webp')->assertOk()->assertContent('old photo');

    // Also after the switch is off, old photos open, and everything can come back.
    $this->stores->on = false;
    $this->get('/media/s/listings/old-m.webp')->assertOk();
    $this->postJson('/admin/files/store', ['what' => 'copy'])->assertJsonValidationErrorFor('store');
    $this->postJson('/admin/files/store', ['what' => 'back'])->assertRedirect();
    $this->artisan('files:store');
    expect(($this->isHere)('media', 'listings/old-m.webp'))->toBeTrue()->and(StoreState::of('media')->freed)->toBe(0);
});

it('deletes in both places, also when the store does not answer at first', function (): void {
    foreach (['papers/a', 'papers/b', 'home-records/7/1/c'] as $path) {
        Storage::disk('local')->put($path, 'x');
    }

    $this->artisan('files:store');
    Storage::disk('local')->delete('papers/a');
    expect(($this->far)('local')->exists('papers/a'))->toBeFalse();

    $this->stores->refuses = true;
    Storage::disk('local')->delete('papers/b');
    Storage::disk('local')->deleteDirectory('home-records/7');
    expect(($this->isHere)('local', 'papers/b'))->toBeFalse()->and(Goodbye::query()->count())->toBe(2)->and(($this->far)('local')->exists('papers/b'))->toBeTrue();

    $this->stores->refuses = false;
    $this->artisan('files:store');
    expect(Goodbye::query()->count())->toBe(0)->and(($this->far)('local')->allFiles())->toBe([]);
});

it('goes on when the store is down, and never says a key', function (): void {
    Storage::disk('local')->put('papers/a', 'a');
    $this->artisan('files:store');
    $this->stores->broken = true;
    Storage::disk('local')->put('papers/b', 'b');
    expect(Storage::disk('local')->get('papers/b'))->toBe('b');
    $this->artisan('files:store')->assertSuccessful();
    $this->actingAs($this->hq)->getJson('/admin/files/store')->assertOk()->assertJsonPath('stores.1.wrong', 'The store did not answer. We try again in five minutes. If this stays, press Test.')->assertDontSee('secret-key');

    $this->stores->broken = false;
    Goodbye::query()->create(['disk' => 'local', 'path' => 'papers/a', 'is_folder' => false]);
    $this->artisan('files:store');
    expect(($this->far)('local')->exists('papers/a'))->toBeTrue()->and(Goodbye::query()->count())->toBe(0);
    expect(($this->far)('local')->exists('papers/b'))->toBeTrue()->and(StoreState::of('local')->wrong)->toBeNull();
});

it('is a plain folder without a store, and only HQ sees the page', function (): void {
    app()->bind(Stores::class, FarStores::class);
    Storage::forgetDisk(['media', 'local']);
    Storage::disk('local')->put('papers/a', 'a');
    $this->artisan('files:store')->assertSuccessful();
    expect(Storage::disk('local')->get('papers/a'))->toBe('a')->and(Storage::disk('local')->path('papers/a'))->toBe("{$this->root}/here/local/papers/a");
    Storage::disk('local')->delete('papers/a');
    expect(Storage::disk('local')->exists('papers/a'))->toBeFalse();
    $this->getJson('/admin/files/store')->assertUnauthorized();
    $this->actingAs(User::factory()->create())->getJson('/admin/files/store')->assertNotFound();
});

it('asks for two different stores, and never shows a key again', function (): void {
    $this->withoutMiddleware(EnsureRecentSignIn::class);
    $keys = ['photos_bucket' => 'sre-stage-photos', 'photos_key' => 'DO00PHOTOKEY', 'photos_secret' => 'photo-secret-'.str_repeat('a', 20), 'papers_bucket' => 'sre-stage-photos', 'papers_key' => 'DO00PAPERKEY', 'papers_secret' => 'paper-secret-'.str_repeat('b', 20)];
    $this->actingAs($this->hq)->put('/admin/integrations/do-spaces', [...$keys, 'photos_key' => 'short'])->assertSessionHasErrors('photos_key');
    $this->put('/admin/integrations/do-spaces', $keys)->assertSessionHasNoErrors();
    $this->post('/admin/integrations/do-spaces/test')->assertSessionHas('message', 'Photos and papers need two different stores.');
    $this->put('/admin/integrations/do-spaces/switch', ['on' => true])->assertSessionHasErrors('on');
    $this->get('/admin/integrations/do-spaces')->assertOk()->assertDontSee('photo-secret')->assertDontSee('paper-secret')->assertDontSee('DO00PHOTOKEY');
});
