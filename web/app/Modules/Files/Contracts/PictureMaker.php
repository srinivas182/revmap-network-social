<?php

declare(strict_types=1);

namespace App\Modules\Files\Contracts;

interface PictureMaker
{
    /**
     * Turns any picture into small WebP files, without the place or camera details of the old one.
     *
     * @param  string  $folder  such as people/12
     * @param  array<string, int>  $sizes  name => widest
     * @return array{place: string, path: string, width: int, height: int}
     *
     * @throws BadPicture
     */
    public function make(string $folder, string $bytes, array $sizes): array;

    /**
     * The same, as bytes for a private place. Nothing is saved.
     *
     * @throws BadPicture
     */
    public function clean(string $bytes, int $widest): string;

    /**
     * A JPEG on white, because Outlook does not show WebP. Saved as a public file.
     *
     * @return string its address
     *
     * @throws BadPicture
     */
    public function forEmail(string $folder, string $bytes): string;
}
