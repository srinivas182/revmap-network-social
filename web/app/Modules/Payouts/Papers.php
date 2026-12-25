<?php

declare(strict_types=1);

namespace App\Modules\Payouts;

use App\Platform\Settings\Settings;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;

/** Makes the tax papers, with one number after another and none missing. */
final readonly class Papers
{
    public function __construct(private Settings $settings) {}

    /** Call it inside a transaction. The same payment gets each kind of paper once. */
    public function issue(Withdrawal $one, string $kind): TaxPaper
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['tax-papers']);
        $first = $kind === 'adjustment' ? TaxPaper::query()->where('withdrawal_id', $one->id)->where('kind', '<>', 'adjustment')->first() : null;
        $sign = $kind === 'adjustment' ? -1 : 1;
        $get = fn (string $key): string => trim((string) $this->settings->real("billing.seller-{$key}"));

        return TaxPaper::query()->create([
            'no' => (int) TaxPaper::query()->max('no') + 1, 'user_id' => $one->user_id, 'withdrawal_id' => $one->id, 'kind' => $kind, 'gross' => $sign * $one->gross, 'gst' => $sign * $one->gst, 'held' => $sign * $one->held, 'net' => $sign * $one->net, 'at' => now()->startOfSecond(),
            'data' => ['from' => ['name' => $one->to['legal'], 'abn' => $one->to['abn'], 'gst' => $one->to['gst'], 'statement' => $one->to['statement'], 'address' => $one->to['address']], 'by' => ['name' => $get('name'), 'abn' => $get('abn'), 'address' => $get('address'), 'email' => $get('email')], 'onTop' => $one->gst_on_top, 'number' => $one->number(), 'about' => $first?->number(), 'bank' => mb_substr($one->to['number'], -3)],
        ]);
    }

    public function pdf(TaxPaper $paper): Response
    {
        $logo = public_path('brand/email-logo.png');
        $pdf = new Dompdf(new Options(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans', 'chroot' => [resource_path('views')]]));
        $pdf->setPaper('A4');
        $pdf->loadHtml(View::make('paper.payout', ['paper' => $paper, 'logo' => is_file($logo) ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($logo)) : null])->render());
        $pdf->render();

        return response((string) $pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "attachment; filename=\"{$paper->number()}.pdf\"", 'Cache-Control' => 'private, no-store']);
    }
}
