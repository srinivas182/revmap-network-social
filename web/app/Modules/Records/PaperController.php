<?php

declare(strict_types=1);

namespace App\Modules\Records;

use App\Models\User;
use App\Modules\Sellers\Contracts\OwnerCards;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;

/** The whole card as a PDF, for an insurer, a trade or a drawer at home. It says what the owner wrote, and nothing about what it is worth. */
final readonly class PaperController
{
    /** More would make a file that no email takes. */
    private const MOST_PHOTOS = 80;

    public function __invoke(#[CurrentUser] User $user, Request $request, Desk $desk, OwnerCards $cards, int $card): Response
    {
        [$record, $home] = $desk->open($user, $card);
        // What a helper added goes into the file after the owner kept it.
        $record->setRelation('photos', $record->photos->where('is_new', false)->values())->setRelation('things', $record->things->where('is_new', false)->values());
        $isPrivate = $request->boolean('prices');
        $each = max(1, min(3, intdiv(self::MOST_PHOTOS, max(1, $record->rooms->count()))));
        $pictures = $record->photos->where('kind', 'photo')->groupBy('room_id')->map(fn (Collection $some): array => array_values(array_filter($some->take($each)->map(self::picture(...))->all())));
        $logo = public_path('brand/email-logo.png');
        $pdf = new Dompdf(new Options(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans', 'chroot' => [resource_path('views')]]));
        $pdf->setPaper('A4');
        $pdf->loadHtml(View::make('paper.home', [
            'record' => $record, 'home' => $home, 'owner' => $user->name, 'isPrivate' => $isPrivate, 'pictures' => $pictures, 'front' => ($pictures[''] ?? [])[0] ?? null, 'paid' => $record->things->sum(fn (Thing $one): float => (float) $one->paid),
            'logo' => is_file($logo) ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($logo)) : null, 'day' => now()->setTimezone('Australia/Melbourne')->format('j F Y'),
        ])->render());
        $pdf->render();

        return response((string) $pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="property-card-'.(Str::slug($home['address']) ?: 'home').'.pdf"', 'Cache-Control' => 'private, no-store']);
    }

    /** The PDF tool takes a JPG as it is, which is much faster than a WebP. */
    private static function picture(Photo $photo): ?string
    {
        $image = @imagecreatefromstring($photo->bytes(true));

        if ($image === false) {
            return null;
        }

        ob_start();
        imagejpeg($image, null, 76);

        return 'data:image/jpeg;base64,'.base64_encode((string) ob_get_clean());
    }
}
