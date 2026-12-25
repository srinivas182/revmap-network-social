<?php

declare(strict_types=1);

namespace App\Modules\Reports;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\View as ViewFactory;
use Illuminate\Support\Str;

/** Any sheet as a PDF. */
final class Printer
{
    /** @param array<string, mixed> $sheet */
    public function pdf(array $sheet, string $name): Response
    {
        $logo = public_path('brand/email-logo.png');
        $pdf = new Dompdf(new Options(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans', 'chroot' => [resource_path('views')]]));
        $pdf->setPaper('A4');
        $pdf->loadHtml(ViewFactory::make('paper.report', ['sheet' => $sheet, 'logo' => is_file($logo) ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($logo)) : null])->render());
        $pdf->render();

        return response((string) $pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.(Str::slug($name) ?: 'report').'.pdf"', 'Cache-Control' => 'private, no-store']);
    }
}
