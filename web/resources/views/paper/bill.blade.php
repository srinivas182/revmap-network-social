@php
    $money = fn (int $cents): string => '$'.number_format($cents / 100, 2);
    $day = fn ($date): string => $date?->format('j F Y') ?? '';
    $abn = fn (?string $number): string => trim((string) preg_replace('/^(\d\d)(\d{3})(\d{3})(\d{3})$/', '$1 $2 $3 $4', preg_replace('/\D/', '', (string) $number)));
    $seller = $bill->seller ?? [];
    $isTax = ($seller['gst'] ?? false) && $bill->gst > 0;
    $given = $bill->refunds->where('status', '<>', 'failed');
    $gone = (int) $given->sum('amount');
@endphp
<!doctype html>
<html lang="en-AU">
<head>
<meta charset="utf-8">
<title>{{ $back->number ?? $bill->number }}</title>
<style>
    @page { margin: 42px 48px; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 11px; line-height: 1.5; color: #111826; }
    table { width: 100%; border-collapse: collapse; }
    td, th { vertical-align: top; text-align: left; padding: 0; }
    .soft { color: #4b5563; }
    .right { text-align: right; }
    h1 { font-size: 24px; margin: 26px 0 2px; }
    .box { margin-top: 20px; }
    .box td { width: 50%; }
    .lines { margin-top: 24px; }
    .lines th { border-bottom: 2px solid #111826; padding: 6px 0; }
    .lines td { border-bottom: 1px solid #dde3ee; padding: 9px 0; }
    .sum { width: 46%; margin: 12px 0 0 54%; }
    .sum td { padding: 4px 0; }
    .big td { font-size: 15px; font-weight: bold; border-top: 2px solid #111826; padding-top: 8px; }
    .state { display: inline-block; padding: 3px 12px; border-radius: 12px; font-weight: bold; }
    .foot { position: fixed; bottom: 0; left: 0; right: 0; border-top: 1px solid #dde3ee; padding-top: 8px; }
</style>
</head>
<body>
<table><tr>
    <td>@if($logo)<img src="{{ $logo }}" alt="Social Real Estate" style="height: 40px">@else<strong style="font-size: 18px">Social Real Estate</strong>@endif</td>
    <td class="right soft">{{ $seller['name'] ?? '' }}<br>@if($seller['abn'] ?? null)ABN {{ $abn($seller['abn']) }}<br>@endif{{ $seller['address'] ?? '' }}@if($seller['email'] ?? null)<br>{{ $seller['email'] }}@endif</td>
</tr></table>
<h1>{{ $back !== null ? ($isTax ? 'Adjustment note' : 'Refund') : ($isTax ? 'Tax invoice' : 'Invoice') }}</h1>
<span class="soft">{{ $back->number ?? $bill->number }}</span>
<table class="box"><tr>
    <td><span class="soft">To</span><br><strong>{{ $bill->buyer['name'] ?? '' }}</strong>@if($bill->buyer['abn'] ?? null)<br>ABN {{ $abn($bill->buyer['abn']) }}@endif<br>{{ $bill->buyer['email'] ?? '' }}</td>
    @if($back !== null)<td class="right"><span class="soft">Date</span> {{ $day($back->created_at->setTimezone('Australia/Melbourne')) }}<br><span class="soft">For invoice</span> {{ $bill->number }} of {{ $day($bill->issued_on) }}<br>@if($bill->paid_with)<span class="soft">Back to</span> {{ $bill->paid_with }}<br>@endif<span class="state" style="background: #dff3e8; color: #0b5c3b">{{ $back->status === 'done' ? 'Given back' : 'On its way' }}</span></td>
    @else
    <td class="right"><span class="soft">Date</span> {{ $day($bill->issued_on) }}<br>
        @if($bill->status === 'paid')<span class="soft">Paid on</span> {{ $day($bill->paid_at?->setTimezone('Australia/Melbourne')) }}<br>@if($bill->paid_with)<span class="soft">With</span> {{ $bill->paid_with }}<br>@endif<span class="state" style="background: #dff3e8; color: #0b5c3b">{{ $gone === 0 ? 'Paid' : ($gone >= $bill->total ? 'Refunded' : 'Paid, part refunded') }}</span>
        @else<span class="soft">Pay by</span> {{ $day($bill->due_on) }}<br><span class="state" style="background: #fdf0d5; color: #7a4b00">To pay</span>@endif</td>
    @endif
</tr></table>
@if($back !== null)
<table class="lines">
    <tr><th>Why</th><th class="right">Amount</th></tr>
    <tr><td>{{ $back->reason }}</td><td class="right">-{{ $money($back->amount) }}</td></tr>
</table>
<table class="sum">
    @if($back->gst > 0)<tr><td class="soft">Before GST</td><td class="right">-{{ $money($back->amount - $back->gst) }}</td></tr><tr><td class="soft">GST (10%)</td><td class="right">-{{ $money($back->gst) }}</td></tr>@endif
    <tr class="big"><td>Given back</td><td class="right">-{{ $money($back->amount) }}</td></tr>
</table>
@else
<table class="lines">
    <tr><th>For</th><th class="right">Amount</th></tr>
    @foreach($bill->lines as $line)<tr><td>{{ $line->words }}@if($line->full_amount !== null && $line->full_amount > $line->amount)<br><span class="soft">Whole fee {{ $money($line->full_amount) }}. Up to {{ $money($line->full_amount - $line->amount) }} comes later.</span>@endif</td><td class="right">{{ $money($line->amount) }}</td></tr>@endforeach
</table>
<table class="sum">
    @if($isTax)<tr><td class="soft">Before GST</td><td class="right">{{ $money($bill->total - $bill->gst) }}</td></tr><tr><td class="soft">GST (10%)</td><td class="right">{{ $money($bill->gst) }}</td></tr>@endif
    <tr class="big"><td>Total</td><td class="right">{{ $money($bill->total) }}</td></tr>
</table>
@if($given->isNotEmpty())
<table class="lines">
    <tr><th>Refunds</th><th>Date</th><th>Why</th><th class="right">Amount</th></tr>
    @foreach($given as $one)<tr><td>{{ $one->number ?? 'On its way' }}</td><td>{{ $day($one->created_at->setTimezone('Australia/Melbourne')) }}</td><td>{{ $one->reason }}</td><td class="right">-{{ $money($one->amount) }}</td></tr>@endforeach
</table>
<table class="sum"><tr class="big"><td>Paid after refunds</td><td class="right">{{ $money($bill->total - $gone) }}</td></tr></table>
<p class="soft" style="margin-top: 16px">Each refund has {{ $isTax ? 'an adjustment note' : 'a paper' }} of its own, with its own number.</p>
@endif
@endif
<div class="foot soft">{{ $isTax ? 'All amounts are in Australian dollars and include GST.' : 'All amounts are in Australian dollars.' }} Questions? {{ $seller['email'] ?? '' }}</div>
</body>
</html>
