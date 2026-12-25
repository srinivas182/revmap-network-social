<?php

declare(strict_types=1);

use App\Modules\Backups\Backup;
use App\Modules\Backups\BackUpNow;
use App\Modules\Backups\Backups;
use App\Modules\Backups\Cipher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => Storage::fake('backups'));

it('makes a backup that restores with every row', function (): void {
    $backup = app(Backups::class)->run();
    expect($backup->error)->toBeNull()->and($backup->row_counts['migrations'])->toBe(DB::table('migrations')->count());

    // Encrypted: PostgreSQL's own file header must not be readable.
    expect(Storage::disk('backups')->get($backup->file()))->toStartWith('SREBK1')->not->toContain('PGDMP');

    app(Backups::class)->verify($backup);
    expect($backup->verify_ok)->toBeTrue()->and($backup->verify_message)->toContain('All match');
    expect(DB::table('pg_database')->where('datname', 'like', 'sre_restore_test_%')->count())->toBe(0);
});

it('refuses a damaged backup', function (): void {
    $backup = app(Backups::class)->run();
    $file = Storage::disk('backups')->get($backup->file());
    Storage::disk('backups')->put($backup->file(), substr($file, 0, -1).chr(ord($file[-1]) ^ 1));

    expect(app(Backups::class)->verify($backup)->verify_ok)->toBeFalse();
});

it('reports a missing key instead of saving an open copy', function (): void {
    config(['backups.key' => null]);
    $backup = app(Backups::class)->run();

    expect($backup->status)->toBe('failed')->and($backup->error)->toContain('BACKUP_KEY');
    expect(Storage::disk('backups')->allFiles())->toBe([]);
});

it('deletes old backups but always keeps the newest', function (): void {
    $old = Backup::query()->create(['status' => 'done', 'disks' => ['backups'], 'created_at' => now()->subDays(40)]);
    Storage::disk('backups')->put($old->file(), 'old');
    app(Backups::class)->run();

    expect(Backup::query()->count())->toBe(1);
    Storage::disk('backups')->assertMissing($old->file());
});

it('starts from Admin in the background', function (): void {
    Queue::fake();
    $this->actingAs(staff())->post('/admin/backups')->assertRedirect();
    Queue::assertPushed(BackUpNow::class);
});

it('opens only a whole file with the right key', function (int $size): void {
    $stream = function (string $data) {
        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, $data);
        rewind($stream);

        return $stream;
    };
    $key = base64_encode(random_bytes(32));
    $plain = $size === 0 ? '' : random_bytes($size);
    $sealed = $stream('');
    (new Cipher($key))->encrypt($stream($plain), $sealed);
    rewind($sealed);
    $bytes = stream_get_contents($sealed);

    $opened = $stream('');
    (new Cipher($key))->decrypt($stream($bytes), $opened);
    rewind($opened);
    expect(stream_get_contents($opened) === $plain)->toBeTrue();

    $refused = fn (string $data, string $with) => fn () => (new Cipher($with))->decrypt($stream($data), $stream(''));
    expect($refused($bytes, base64_encode(random_bytes(32))))->toThrow(RuntimeException::class);
    expect($refused(substr($bytes, 0, -5), $key))->toThrow(RuntimeException::class);
    expect($refused($bytes.'x', $key))->toThrow(RuntimeException::class);
})->with([0, 10, 1_048_576, 2_500_000]);

it('restores only into an empty database', function (): void {
    app(Backups::class)->run();
    $this->artisan('platform:restore')->expectsOutputToContain('not empty')->assertFailed();
    expect(DB::table('migrations')->count())->toBeGreaterThan(0);
});

it('makes a backup every few minutes, and fewer when one takes long', function (): void {
    $backups = app(Backups::class);
    expect($backups->isDue())->toBeTrue()->and($backups->isLate())->toBeTrue();

    $last = Backup::query()->create(['status' => 'done', 'disks' => ['backups'], 'created_at' => now(), 'finished_at' => now()->addSeconds(5)]);
    expect($backups->isDue())->toBeFalse();
    $this->travel(10)->minutes();
    expect($backups->isDue())->toBeTrue()->and($backups->isLate())->toBeFalse();

    // Two minutes for one copy: the next one waits twenty.
    $last->update(['finished_at' => $last->created_at->addMinutes(2)]);
    expect($backups->isDue())->toBeFalse();
    $this->travel(10)->minutes();
    expect($backups->isDue())->toBeTrue();

    // One that was cut off by a restart does not stop the others for ever.
    $last->update(['status' => 'running', 'finished_at' => null]);
    expect($backups->isDue())->toBeFalse();
    $this->travel(5)->hours();
    expect($backups->isDue())->toBeTrue();
});

it('keeps every backup of a day, and then one for each day', function (): void {
    foreach ([1, 5, 23, 49, 50, 51, 73] as $hours) {
        $one = Backup::query()->create(['status' => 'done', 'disks' => ['backups'], 'created_at' => now()->startOfDay()->addHours(12)->subHours($hours)]);
        Storage::disk('backups')->put($one->file(), 'copy');
    }

    $this->travelTo(now()->startOfDay()->addHours(12));
    app(Backups::class)->run();
    // The new one, three of the last day, one from two days ago and one from three days ago.
    expect(Backup::query()->count())->toBe(6)->and(Storage::disk('backups')->files('database'))->toHaveCount(6);
});

it('keeps photos and private files a second time, and brings them back', function (): void {
    Storage::fake('media');
    Storage::fake('local');
    Storage::fake('backups-offsite');
    $this->artisan('platform:copy-files')->expectsOutputToContain('one place only')->assertSuccessful();

    config(['backups.files' => 'backups-offsite']);
    Storage::disk('media')->put('a/1.webp', 'photo');
    Storage::disk('local')->put('papers/x', 'sealed');
    $this->artisan('platform:copy-files')->expectsOutputToContain('2 files copied');
    $this->artisan('platform:copy-files')->expectsOutputToContain('0 files copied');

    // The server is gone.
    Storage::disk('media')->delete('a/1.webp');
    Storage::disk('local')->delete('papers/x');
    // An empty disk is a new server. Nothing may be tidied away then.
    $this->travel(60)->days();
    $this->artisan('platform:copy-files --full')->expectsOutputToContain('0 old copies deleted');
    $this->artisan('platform:copy-files --back')->expectsOutputToContain('2 files came back');
    expect(Storage::disk('local')->get('papers/x'))->toBe('sealed');

    // Someone left. After as long as a backup lives, their paper is gone in both places.
    Storage::disk('local')->put('papers/y', 'other');
    Storage::disk('local')->delete('papers/x');
    $this->artisan('platform:copy-files --full')->expectsOutputToContain('1 old copies deleted');
    Storage::disk('backups-offsite')->assertMissing('files/local/papers/x')->assertExists('files/local/papers/y');
});
