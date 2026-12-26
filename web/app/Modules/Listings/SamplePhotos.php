<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Platform\Samples\StockPhoto;

/** Five photos for each sample home: outside, living, kitchen, bedroom, bathroom. A drawing takes the place of a photo that does not come. */
final class SamplePhotos
{
    /** The first seven are homes in New South Wales and Victoria. */
    private const FRONT = [
        '1587094313669-faf7668ed8a8', '1720175338668-2e96d090d780', '1720175356041-6b1c963e0075', '1679984743278-1e325c4c899a', '1691709997089-d7830bd2074e', '1579678929710-862f8e01c0b2', '1600732143075-4ec4f7a4d8f3',
        '1564013799919-ab600027ffc6', '1600585154340-be6161a56a0c', '1600047509807-ba8f99d2cdde', '1600566753190-17f0baa2a6c3', '1628744448840-55bdb2497bd4', '1583608205776-bfd35f0d9f83', '1613490493576-7fde63acd811',
        '1523217582562-09d0def993a6', '1475855581690-80accde3ae2b', '1600596542815-ffad4c1539a9', '1580587771525-78b9dba3b914', '1512917774080-9991f1c4c750', '1613977257363-707ba9348227', '1570129477492-45c003edd2be', '1598228723793-52759bba239c', '1592595896551-12b371d546d5',
    ];

    private const LIVING = ['1600210492486-724fe5c67fb0', '1600607687939-ce8a6c25118c', '1554995207-c18c203602cb', '1493809842364-78817add7ffb', '1600566753086-00f18fb6b3ea', '1560448204-e02f11c3d0e2', '1565182999561-18d7dc61c393', '1598928506311-c55ded91a20c', '1586023492125-27b2c045efd7'];

    private const KITCHEN = ['1600585152220-90363fe7e115', '1484154218962-a197022b5858', '1556911220-bff31c812dba', '1507089947368-19c1da9775ae', '1600489000022-c2086d79f9d4', '1560185007-cde436f6a4d0', '1560440021-33f9b867899d'];

    private const BEDROOM = ['1616594039964-ae9021a400a0', '1505693416388-ac5ce068fe85', '1540518614846-7eded433c457', '1560185893-a55cbc8c57e8', '1595526114035-0d45ed16cfbf'];

    private const BATHROOM = ['1584622650111-993a426fbf0a', '1552321554-5fefe8c9ef14', '1560448075-bb485b067938', '1600566752355-35792bedcfea'];

    /** @return array<string, string> the part of the home => the picture */
    public static function of(int $home): array
    {
        $parts = ['front' => self::FRONT, 'living' => self::LIVING, 'kitchen' => self::KITCHEN, 'bedroom' => self::BEDROOM, 'bathroom' => self::BATHROOM];

        $pictures = [];

        foreach ($parts as $part => $ids) {
            $pictures[$part] = StockPhoto::home($ids[$home % count($ids)]) ?? HomeDrawing::make($part, $home);
        }

        return $pictures;
    }
}
