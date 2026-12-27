<?php

declare(strict_types=1);

/*
 * Two habits open most holes: words of a visitor inside a question to the database, and words of a visitor drawn as a page.
 * Both are looked for in every file. What is allowed stands here with its reason.
 */
it('never puts a value inside a question to the database', function (): void {
    // Each of these is chosen from words that stand in our own code. Nothing that a person typed gets there.
    $ours = ['Modules/Assistant/MyAssistantController.php $chat', 'Modules/Listings/AgencyHomes.php $when', 'Modules/Scale/MakeLoad.php $table', 'Platform/Reports/Months.php $sum'];
    $found = [];

    foreach (glob(app_path('{Modules,Platform}/{*,*/*,*/*/*,*/*/*/*}.php'), GLOB_BRACE) ?: [] as $file) {
        if (str_contains($file, '/Tests/') || str_contains($file, '/Migrations/')) {
            continue;
        }

        foreach (file($file) ?: [] as $line) {
            // whereRaw("... {$something} ...") and its brothers.
            if (preg_match('/(?:whereRaw|orWhereRaw|havingRaw|orderByRaw|groupByRaw|selectRaw|DB::(?:select|statement|insert|update|delete|raw|unprepared))\(\s*"[^"]*\{?\$(\w+)/', $line, $part) === 1) {
                $found[] = str_replace(app_path().'/', '', $file).' $'.$part[1];
            }
        }
    }

    expect(array_values(array_diff($found, $ours)))->toBe([]);
});

it('draws words as a page only where the server made them safe', function (): void {
    $allowed = [
        // The server took every tag out that it did not make itself.
        'ui/public/words.tsx',
        // A square code, drawn in the browser from an address.
        'pages/access/authenticator.tsx', 'pages/inspections/run.tsx', 'pages/sharing/post-kit.tsx', 'pages/sharing/print.tsx',
    ];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('js')));
    $found = [];

    foreach ($files as $file) {
        if (is_file((string) $file) && preg_match('/dangerouslySetInnerHTML|\.innerHTML\s*=|document\.write|\beval\(|new Function\(/', (string) file_get_contents((string) $file)) === 1 && ! str_contains((string) $file, '.test.')) {
            $found[] = str_replace(resource_path('js').'/', '', (string) $file);
        }
    }

    sort($found);
    sort($allowed);
    expect($found)->toBe($allowed);
});
