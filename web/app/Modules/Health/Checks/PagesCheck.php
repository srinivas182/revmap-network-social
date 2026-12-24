<?php

declare(strict_types=1);

namespace App\Modules\Health\Checks;

use App\Modules\Health\Check;
use App\Modules\Health\CheckResult;
use App\Modules\Health\Status;
use Illuminate\Support\Facades\Http;

/** Pages made on the server. Without them the site works, but Google reads less. */
final class PagesCheck implements Check
{
    public function name(): string
    {
        return 'Pages for Google and AI search';
    }

    public function run(): CheckResult
    {
        if (! config('inertia.ssr.enabled')) {
            return new CheckResult(Status::Warn, 'Switched off');
        }

        $up = rescue(fn (): bool => Http::timeout(3)->get(config('inertia.ssr.url').'/health')->successful(), false, false);

        return $up ? new CheckResult(Status::Ok, 'Working') : new CheckResult(Status::Warn, 'Not answering');
    }
}
