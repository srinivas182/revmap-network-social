<?php

declare(strict_types=1);

namespace App\Modules\Sellers;

use App\Platform\Support\SafeFiles;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;

/** Proof files: encrypted, opened only by the owner and the person at SRE who checks. */
final readonly class Papers
{
    public function __construct(private SafeFiles $files) {}

    /**
     * @param  list<UploadedFile>  $files
     * @return list<array{path: string, name: string, mime: string, size: int}>
     */
    public function store(array $files): array
    {
        return $this->files->store('proofs', $files);
    }

    public function open(Proof $proof, int $at): Response
    {
        $file = $proof->files_gone_at === null ? ($proof->files[$at] ?? null) : null;

        return $this->files->open($file ?? abort(404));
    }

    public function drop(Proof $proof): void
    {
        $this->files->drop($proof->files);
        $proof->update(['files_gone_at' => now(), 'files' => array_map(fn (array $one): array => [...$one, 'path' => ''], $proof->files)]);
    }

    /** Only needed for the decision. */
    public function dropOld(): int
    {
        $old = Proof::query()->whereNull('files_gone_at')->where('decided_at', '<', now()->subDays(30))->limit(500)->get();
        $old->each($this->drop(...));

        return $old->count();
    }
}
