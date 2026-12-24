<?php

declare(strict_types=1);

namespace App\Modules\Health\Checks;

use App\Modules\Health\Check;
use App\Modules\Health\CheckResult;
use App\Modules\Health\Status;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

final class FilesCheck implements Check
{
    public function name(): string
    {
        return 'File storage';
    }

    public function run(): CheckResult
    {
        $disk = Storage::disk();
        $path = 'health/'.Str::uuid().'.txt';

        try {
            if (! $disk->put($path, 'ok') || $disk->get($path) !== 'ok') {
                throw new RuntimeException('File storage did not keep a test file.');
            }
        } finally {
            $disk->delete($path);
        }

        return new CheckResult(Status::Ok, 'Saves and reads files');
    }
}
