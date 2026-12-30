<?php

declare(strict_types=1);

namespace App\Modules\Pulse;

use Illuminate\Support\Facades\DB;

/** Counts what someone did on the page of a home. */
final class Beat
{
    /** What the page can tell us. The words are the ones the agent reads. */
    public const KINDS = [
        'view' => 'Opened the page', 'photos' => 'Looked at the photos', 'allphotos' => 'Saw all photos', 'offerstart' => 'Started an offer', 'plan' => 'Looked at the floor plan', 'video' => 'Played the video', 'tour' => 'Walked through in 3D', 'map' => 'Looked at the map', 'times' => 'Looked at the inspection times',
        'papers' => 'Looked at the documents', 'cost' => 'Counted the cost to buy', 'save' => 'Saved the home', 'share' => 'Shared the home', 'call' => 'Pressed Call',
    ];

    public const WAYS = ['email' => 'Email', 'print' => 'Print', 'facebook' => 'Facebook', 'linkedin' => 'LinkedIn', 'pinterest' => 'Pinterest', 'whatsapp' => 'WhatsApp', 'x' => 'X', 'member' => 'SRE Contacts', 'link' => 'Copied link', 'sms' => 'Text message', 'qr' => 'QR code'];

    public function count(int $listingId, ?int $userId, string $kind, string $way, string $zone): void
    {
        $now = now($zone);
        DB::statement('insert into home_pulses (listing_id, user_id, kind, way, day, hour, times) values (?, ?, ?, ?, ?, ?, 1) on conflict (listing_id, user_id, kind, way, day, hour) do update set times = least(home_pulses.times + 1, 1000)', [$listingId, $userId, $kind, $way, $now->toDateString(), $now->hour]);
    }

    /** After a year nobody needs to know what one person looked at. */
    public function forget(): int
    {
        return DB::table('home_pulses')->where('day', '<', today()->subYear()->toDateString())->delete();
    }
}
