<?php

declare(strict_types=1);

namespace App\Modules\Watchover;

use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Settings\Settings;
use App\Platform\Support\Scrub;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/** Hears about faults. It never makes one itself, and never slows a page: it only leaves a note for the background. */
final class Catcher
{
    /** A fault while we note a fault would go round and round. */
    private bool $isBusy = false;

    public function __construct(private readonly Features $features, private readonly Settings $settings) {}

    public function thrown(Throwable $error, ?string $job = null): void
    {
        $this->quietly(function () use ($error, $job): void {
            // The words of a database error hold the values that were saved. Only the question and the reason stay.
            $words = $error instanceof QueryException ? "{$error->getPrevious()?->getMessage()} ({$error->getSql()})" : $error->getMessage();
            $kind = class_basename($error);
            $where = $this->where($error);
            $this->note($job === null ? 'server' : 'job', $kind.($where[0] ?? ''), $job === null ? "{$kind}: {$words}" : "{$job}: {$words}", $job === null ? $this->route() : null, $where, null);
        });
    }

    public function served(Request $request, int $milliseconds): void
    {
        $this->quietly(function () use ($milliseconds): void {
            $slow = (int) $this->settings->get('watchover.slow-ms');
            $page = $this->route();

            if ($milliseconds >= $slow && $page !== null && ! str_starts_with($page, '/admin/ideas/pack')) {
                $this->note('slow', $page, "Slow page: {$page}", $page, ['It took '.round($milliseconds / 1000, 1).' seconds. Slow is '.round($slow / 1000, 1).' or more.'], null);
            }
        });
    }

    /** @param  list<string>  $trace */
    public function seen(string $place, string $words, ?string $page, array $trace, string $who): void
    {
        $this->quietly(fn () => $this->note($place, $words.($trace[0] ?? ''), $words, Scrub::page($page), $trace, $who));
    }

    /** @param  list<string>  $trace */
    private function note(string $place, string $same, string $words, ?string $page, array $trace, ?string $who): void
    {
        $words = mb_substr((string) preg_replace('/\s+/', ' ', Scrub::clean($words)), 0, 200);
        // Numbers and line numbers change. The fault stays the same.
        $print = hash('xxh128', $place.'|'.preg_replace('/\d+/', '#', Scrub::clean($same)));
        // A storm of one fault must not become a storm in the queue.
        $extra = "watchover:more:{$print}";

        if (! RateLimiter::attempt("watchover:{$print}", 20, fn (): bool => true)) {
            Cache::add($extra, 0, 3600);
            Cache::increment($extra);

            return;
        }

        KeepFault::dispatch($print, $place, $words, $page, array_map(fn (string $one): string => mb_substr(Scrub::clean($one), 0, 200), array_slice($trace, 0, 12)), (string) config('app.version', 'local'), 1 + (int) Cache::pull($extra, 0), $who === null ? null : substr(hash_hmac('sha256', $who.'|'.today()->toDateString(), (string) config('app.key')), 0, 16));
    }

    /** @return list<string> our own code only, without the values it worked with */
    private function where(Throwable $error): array
    {
        $all = [['file' => $error->getFile(), 'line' => $error->getLine(), 'function' => ''], ...$error->getTrace()];
        $ours = array_filter($all, fn (array $one): bool => str_starts_with($one['file'] ?? '', base_path('app').'/') || str_starts_with($one['file'] ?? '', base_path('routes').'/'));

        return array_values(array_map(fn (array $one): string => str_replace(base_path().'/', '', $one['file'] ?? '').':'.($one['line'] ?? 0).($one['function'] === '' ? '' : " {$one['function']}()"), $ours === [] ? array_slice($all, 0, 3) : $ours));
    }

    /** The shape of the address, such as /property/{slug}. Never which one. */
    private function route(): ?string
    {
        $uri = request()->route()?->uri();

        return is_string($uri) ? '/'.ltrim($uri, '/') : null;
    }

    private function quietly(Closure $work): void
    {
        if ($this->isBusy) {
            return;
        }

        $this->isBusy = true;

        try {
            if ($this->features->audience('module.watchover') !== Audience::Off) {
                $work();
            }
        } catch (Throwable) {
            // The site matters more than the note.
        } finally {
            $this->isBusy = false;
        }
    }
}
