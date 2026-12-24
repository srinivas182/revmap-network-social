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
