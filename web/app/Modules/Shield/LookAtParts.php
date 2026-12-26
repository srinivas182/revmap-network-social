<?php

declare(strict_types=1);

namespace App\Modules\Shield;

use Composer\InstalledVersions;
use Composer\Semver\Semver;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Asks each night if a fault became known in a part that we use. Our own checks look at it only when something changes here. */
final class LookAtParts extends Command
{
    protected $signature = 'shield:parts';

    protected $description = 'Look for known faults in the parts we use';

    public function handle(Guard $guard): int
    {
        $parts = [];

        foreach (InstalledVersions::getAllRawData()[0]['versions'] ?? [] as $name => $one) {
            isset($one['version']) && ! $one['dev_requirement'] && $parts[$name] = (string) $one['version'];
        }

        try {
            $known = Http::timeout(20)->retry(2, 2000)->asForm()->post('https://packagist.org/api/security-advisories/', ['packages' => array_keys($parts)])->throw()->json('advisories');
        } catch (Throwable) {
            $this->warn('Packagist did not answer. We ask again tomorrow.');

            return self::SUCCESS;
        }

        foreach (is_array($known) ? $known : [] as $name => $all) {
            foreach (is_array($all) ? $all : [] as $one) {
                $fits = isset($parts[$name]) && rescue(fn (): bool => Semver::satisfies($parts[$name], str_replace('|', '||', str_replace('||', '|', (string) $one['affectedVersions']))), false, false);

                if ($fits) {
                    $isBad = in_array($one['severity'] ?? null, ['high', 'critical'], true);
                    $guard->tell("part.{$name}.".($one['cve'] ?? $one['advisoryId'] ?? md5((string) $one['title'])), $isBad ? 'high' : 'medium', "A fault is known in {$name}", mb_substr("{$one['title']}. We use {$parts[$name]}.", 0, 280), 'Tell the developers today. They take the mended version, and the checks run before it goes live.');
                    $this->error("{$name}: {$one['title']}");
                }
            }
        }

        $this->info(count($parts).' parts looked at.');

        return self::SUCCESS;
    }
}
