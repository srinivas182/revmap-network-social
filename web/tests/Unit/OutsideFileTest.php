<?php

declare(strict_types=1);

use App\Platform\Net\OutsideFile;
use App\Platform\Net\RefusedFile;
use GuzzleHttp\Handler\CurlFactory;
use GuzzleHttp\Psr7\Request;

/*
 * Found on 27 December 2026 by walking a story: the real client refused one of our options, so no photo of any CRM
 * arrived. The other tests use fake answers, and those accept everything. This one asks the real client.
 */
it('uses only options that the real client accepts', function (): void {
    $options = OutsideFile::options('photos.example.test', 443, '93.184.216.34', 5 * 1024 * 1024);
    $handle = (new CurlFactory(1))->create(new Request('GET', 'https://photos.example.test/1.jpg'), $options);
    expect($handle->handle)->toBeInstanceOf(CurlHandle::class);
});

it('stops a file that is too big on the way', function (): void {
    $watch = OutsideFile::options('photos.example.test', 443, '93.184.216.34', 5 * 1024 * 1024)['progress'];
    $watch(0, 1000);
    $watch(4 * 1024 * 1024, 100);
    expect(fn () => $watch(0, 6 * 1024 * 1024))->toThrow(RefusedFile::class, 'The file is over 5 MB.')->and(fn () => $watch(6 * 1024 * 1024, 0))->toThrow(RefusedFile::class);
});
