<?php

declare(strict_types=1);

return [

    // Only for a test server: these accounts sign in with 123456. The live server refuses to start when it is on.
    'test_code' => (bool) env('SRE_TEST_CODE', false),

    // Emails, separated by commas. Nobody else can use the test code.
    'test_accounts' => array_values(array_filter(array_map(fn (string $one): string => strtolower(trim($one)), explode(',', (string) env('SRE_TEST_ACCOUNTS', ''))))),

    // A server on one of these names is the live one, whatever APP_ENV says.
    'live_names' => ['socialrealestate.ai', 'www.socialrealestate.ai'],

];
