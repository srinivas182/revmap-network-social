<?php

declare(strict_types=1);

use Symfony\Component\Finder\Finder;

it('keeps modules apart', function (): void {
    $broken = [];
    $root = dirname(__DIR__, 2).'/app/';

    foreach (Finder::create()->files()->name('*.php')->notPath('Tests/')->in([$root.'Modules', $root.'Platform', $root.'Models']) as $file) {
        $own = str_starts_with($file->getPathname(), $root.'Modules/') ? explode('/', $file->getRelativePathname())[0] : null;
        preg_match_all('/App\\\\Modules\\\\(\w+)\\\\(\w+)/', $file->getContents(), $uses, PREG_SET_ORDER);

        foreach ($uses as [$text, $module, $part]) {
            // A module may use another only through its Contracts folder. Tests may walk through several.
            if ($module !== $own && ($own === null || $part !== 'Contracts')) {
                $broken[] = $file->getRelativePathname()." uses {$text}";
            }
        }
    }

    expect($broken)->toBe([]);
});

arch('no debug code')->expect(['dd', 'dump', 'ray', 'var_dump', 'die'])->not->toBeUsed();
arch('strict types everywhere')->expect('App')->toUseStrictTypes();
arch('classes are final')->expect('App\Modules')->classes()->toBeFinal()->ignoring('App\Modules\*\Contracts');
arch('env is read only in config')->expect('env')->not->toBeUsedIn('App');
