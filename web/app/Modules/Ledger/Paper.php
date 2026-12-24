<?php

declare(strict_types=1);

namespace App\Modules\Ledger;

use App\Models\User;
use App\Platform\Settings\Settings;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\View as ViewFactory;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** A statement as a PDF, or as a table for Excel. */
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

    /**
     * @param  list<string>  $head
     * @param  iterable<list<string|int|float|null>>  $rows
     */
    public static function table(string $name, array $head, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($head, $rows): void {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                return;
            }

            fputcsv($out, $head, escape: '');

            foreach ($rows as $row) {
                // Words that start like a formula must stay words in Excel. Numbers may be negative.
                fputcsv($out, array_map(fn (string|int|float|null $cell): string|int|float|null => is_string($cell) && preg_match('/^[=+\-@\t]/', $cell) === 1 ? "'{$cell}" : $cell, $row), escape: '');
            }

            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}
