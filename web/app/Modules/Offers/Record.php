<?php

declare(strict_types=1);

namespace App\Modules\Offers;

use App\Modules\Listings\Contracts\VisitHome;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\View as ViewFactory;

/** The whole record of one round as a PDF, for a dispute. Every line comes from tables that cannot be changed. */
final class Record
{
    public function pdf(Round $round, VisitHome $home): Response
    {
        $logo = public_path('brand/email-logo.png');
        $pdf = new Dompdf(new Options(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans', 'chroot' => [resource_path('views')]]));
        $pdf->setPaper('A4');
        $pdf->loadHtml(ViewFactory::make('paper.offers', ['round' => $round->load(['offers.versions', 'steps']), 'home' => $home, 'rules' => Rules::of($round, $home->zone), 'who' => Step::WHO, 'logo' => is_file($logo) ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($logo)) : null])->render());
        $pdf->render();

        return response((string) $pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "attachment; filename=\"sre-offers-{$round->id}.pdf\"", 'Cache-Control' => 'private, no-store']);
    }
}
