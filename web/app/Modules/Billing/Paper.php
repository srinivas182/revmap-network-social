<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\View as ViewFactory;

/** An invoice as a PDF. It is made from what was saved on the day, so it never changes. */
final class Paper
{
    public function bill(Bill $bill): Response
    {
        $logo = public_path('brand/email-logo.png');
        $options = new Options(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans', 'chroot' => [resource_path('views')]]);
        $pdf = new Dompdf($options);
        $pdf->setPaper('A4');
        $pdf->loadHtml(ViewFactory::make('paper.bill', ['bill' => $bill, 'logo' => is_file($logo) ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($logo)) : null])->render());
        $pdf->render();

        return response((string) $pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "attachment; filename=\"{$bill->number}.pdf\"", 'Cache-Control' => 'private, no-store']);
    }
}
