<?php

declare(strict_types=1);

namespace App\Modules\Shield;

use App\Models\User;
use App\Modules\Shield\Contracts\Sign;
use App\Modules\Shield\Contracts\Watch;
use App\Platform\Features\Features;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/** Every file that anyone sends goes through here before any page sees it, so no upload can be forgotten. */
final class CheckFiles
{
    /** The most that the virus check reads. */
    private const MOST = 25 * 1024 * 1024;

    public function __construct(private readonly Features $features, private readonly Scanner $scanner, private readonly Watch $watch) {}

    public function handle(Request $request, Closure $next): Response
    {
        $files = Arr::dot($request->allFiles());

        // Files from a CRM are text that we read ourselves and never pass on.
        if ($files === [] || $request->is('feeds/*') || ! $this->features->enabled('shield.files', $request->user() instanceof User ? $request->user() : null)) {
            return $next($request);
        }

        foreach ($files as $field => $file) {
            if ($file instanceof UploadedFile && $file->isValid()) {
                $this->check($request, Str::before((string) $field, '.'), $file);
            }
        }

        return $next($request);
    }

    private function check(Request $request, string $field, UploadedFile $file): void
    {
        $user = $request->user() instanceof User ? $request->user() : null;

        if ((int) $file->getSize() > self::MOST) {
            // Only HQ loads files this big, such as addresses of a whole state. The check cannot read them.
            if ($user?->is_staff === true && $request->is('admin/*')) {
                return;
            }

            throw ValidationException::withMessages([$field => 'This file is too big. Please use one under 25 MB.']);
        }

        $open = fopen($file->getRealPath(), 'rb');

        try {
            $virus = $open === false ? throw new NoAnswer('The file cannot be read.') : $this->scanner->check($open);
        } catch (NoAnswer $problem) {
            report($problem);
            $this->watch->note(Sign::NoCheck, detail: ['why' => Str::limit($problem->getMessage(), 100)]);

            throw ValidationException::withMessages([$field => 'We cannot check files for viruses right now. Please try again in a few minutes.']);
        } finally {
            is_resource($open) && fclose($open);
        }

        if ($virus !== null) {
            $this->watch->note(Sign::BadFile, $user?->email, $user, ['virus' => Str::limit($virus, 80), 'page' => $request->path()]);

            throw ValidationException::withMessages([$field => 'This file holds a virus, so we did not save it. Please check your computer, and send another file.']);
        }
    }
}
