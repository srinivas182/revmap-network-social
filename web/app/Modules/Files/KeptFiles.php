<?php

declare(strict_types=1);

namespace App\Modules\Files;

use Illuminate\Filesystem\FilesystemAdapter as Disk;
use League\Flysystem\Config;
use League\Flysystem\DirectoryListing;
use League\Flysystem\FileAttributes;
use League\Flysystem\FilesystemAdapter;
use Throwable;

/**
 * A folder of this server with a store behind it. A file is always saved here first, so nobody waits for the store and an
 * upload never fails because of it. Copier brings it to the store. A file that is not here any more is read from there.
 * Without a store it is the same plain folder as before.
 */
final class KeptFiles implements FilesystemAdapter
{
    public function __construct(private readonly string $name, private readonly FilesystemAdapter $here) {}

    public function fileExists(string $path): bool
    {
        return $this->here->fileExists($path) || ($this->far()?->exists($path) ?? false);
    }

    public function directoryExists(string $path): bool
    {
        return $this->here->directoryExists($path) || ($this->far()?->directoryExists($path) ?? false);
    }

    public function write(string $path, string $contents, Config $config): void
    {
        $this->here->write($path, $contents, $config);
    }

    public function writeStream(string $path, $contents, Config $config): void
    {
        $this->here->writeStream($path, $contents, $config);
    }

    public function read(string $path): string
    {
        $far = $this->here->fileExists($path) ? null : $this->far();

        return $far === null ? $this->here->read($path) : $far->getAdapter()->read($path);
    }

    public function readStream(string $path)
    {
        $far = $this->here->fileExists($path) ? null : $this->far();

        return $far === null ? $this->here->readStream($path) : $far->getAdapter()->readStream($path);
    }

    public function delete(string $path): void
    {
        $this->here->delete($path);
        $this->forget($path, false);
    }

    public function deleteDirectory(string $path): void
    {
        $this->here->deleteDirectory($path);
        $this->forget($path, true);
    }

    public function createDirectory(string $path, Config $config): void
    {
        $this->here->createDirectory($path, $config);
    }

    public function setVisibility(string $path, string $visibility): void
    {
        $this->here->setVisibility($path, $visibility);
    }

    public function visibility(string $path): FileAttributes
    {
        return $this->about($path)->visibility($path);
    }

    public function mimeType(string $path): FileAttributes
    {
        return $this->about($path)->mimeType($path);
    }

    public function lastModified(string $path): FileAttributes
    {
        return $this->about($path)->lastModified($path);
    }

    public function fileSize(string $path): FileAttributes
    {
        return $this->about($path)->fileSize($path);
    }

    /** Everything that is here, and after it what is only in the store. */
    public function listContents(string $path, bool $deep): iterable
    {
        $seen = [];

        foreach ($this->here->listContents($path, $deep) as $one) {
            $seen[$one->path()] = true;
            yield $one;
        }

        $far = $this->far();

        foreach ($far === null ? [] : new DirectoryListing($far->getAdapter()->listContents($path, $deep)) as $one) {
            isset($seen[$one->path()]) || str_starts_with(basename($one->path()), '.') || yield $one;
        }
    }

    public function move(string $source, string $destination, Config $config): void
    {
        $this->copy($source, $destination, $config);
        $this->delete($source);
    }

    public function copy(string $source, string $destination, Config $config): void
    {
        $this->here->writeStream($destination, $this->readStream($source), $config);
    }

    private function about(string $path): FilesystemAdapter
    {
        return $this->here->fileExists($path) ? $this->here : ($this->far()?->getAdapter() ?? $this->here);
    }

    /** What is deleted here must be gone there too. When the store does not answer, Copier tries again until it is. */
    private function forget(string $path, bool $isFolder): void
    {
        $far = $this->far();

        if ($far === null) {
            return;
        }

        try {
            $isFolder ? $far->getAdapter()->deleteDirectory($path) : $far->getAdapter()->delete($path);
        } catch (Throwable $no) {
            report($no);
            Goodbye::query()->create(['disk' => $this->name, 'path' => $path, 'is_folder' => $isFolder]);
        }
    }

    private function far(): ?Disk
    {
        // Before the database is there, such as while the site is being built, there is no store either.
        return rescue(fn (): ?Disk => app(FarStores::class)->disk($this->name), report: false);
    }
}
