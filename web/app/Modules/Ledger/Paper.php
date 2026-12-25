<?php

declare(strict_types=1);

namespace App\Modules\Ledger;

use App\Models\User;
use App\Platform\Settings\Settings;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\View as ViewFactory;

/** A statement as a PDF. */
final class Paper
{
    public function __construct(private readonly Settings $settings) {}

    public function pdf(User $user, Statement $statement): Response
    {
        $logo = public_path('brand/email-logo.png');
        $pdf = new Dompdf(new Options(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans', 'chroot' => [resource_path('views')]]));
        $pdf->setPaper('A4');
        $pdf->loadHtml(ViewFactory::make('paper.statement', ['user' => $user, 'statement' => $statement, 'seller' => ['name' => $this->settings->get('billing.seller-name'), 'abn' => $this->settings->get('billing.seller-abn'), 'email' => $this->settings->get('billing.seller-email')], 'logo' => is_file($logo) ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($logo)) : null])->render());
        $pdf->render();

        return response((string) $pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "attachment; filename=\"sre-statement-{$statement->period->key}.pdf\"", 'Cache-Control' => 'private, no-store']);
    }
}
