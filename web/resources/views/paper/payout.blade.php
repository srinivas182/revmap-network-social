@php
    $money = fn (int $cents): string => ($cents < 0 ? '-' : '').'$'.number_format(abs($cents) / 100, 2);
    $from = $paper->data['from'];
    $by = $paper->data['by'];
    $onTop = $paper->data['onTop'];
    $before = $onTop ? $paper->gross : $paper->gross - $paper->gst;
@endphp
<!doctype html>
<html lang="en-AU">
<head>
<meta charset="utf-8">
<title>{{ $paper->number() }}</title>
<style>
    @page { margin: 42px 48px 60px; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 11px; line-height: 1.5; color: #111826; }
    table { width: 100%; border-collapse: collapse; }
    td, th { vertical-align: top; text-align: left; padding: 0; }
    .soft { color: #4b5563; }
    .right { text-align: right; white-space: nowrap; }
    h1 { font-size: 23px; margin: 26px 0 2px; }
    .who { margin-top: 20px; }
    .who td { width: 50%; }
    .lines { margin-top: 26px; }
    .lines th { border-bottom: 2px solid #111826; padding: 6px 0; }
    .lines td { border-bottom: 1px solid #dde3ee; padding: 9px 0; }
    .lines .big td { border-bottom: 0; border-top: 2px solid #111826; font-size: 14px; font-weight: bold; }
    .foot { margin-top: 22px; }
</style>
</head>
<body>
@if($logo)<img src="{{ $logo }}" alt="Social Real Estate" style="height: 40px">@else<strong style="font-size: 18px">Social Real Estate</strong>@endif
<h1>{{ match($paper->kind) { 'invoice' => 'Recipient created tax invoice', 'adjustment' => $paper->gst !== 0 ? 'Recipient created adjustment note' : 'Adjustment note', default => 'Payment note' } }}</h1>
<span class="soft">{{ $paper->number() }}, {{ $paper->at->setTimezone('Australia/Melbourne')->format('j F Y') }}</span>
<table class="who"><tr>
    <td><strong>From (supplier)</strong><br>{{ $from['name'] }}@if($from['abn'])<br>ABN {{ $from['abn'] }}@endif<br>{{ $from['address']['street'] }}<br>{{ $from['address']['suburb'] }} {{ $from['address']['state'] }} {{ $from['address']['postcode'] }}</td>
    <td><strong>To (recipient, who made this paper)</strong><br>{{ $by['name'] }}@if($by['abn'])<br>ABN {{ $by['abn'] }}@endif @if($by['address'])<br>{{ $by['address'] }}@endif @if($by['email'])<br>{{ $by['email'] }}@endif</td>
</tr></table>
<table class="lines">
    <tr><th>What</th><th class="right">Amount</th></tr>
    <tr><td>Rewards for introducing people and sharing homes on Social Real Estate, payment {{ $paper->data['number'] }}@if($paper->data['about'])<br><span class="soft">Changes {{ $paper->data['about'] }}, because the bank sent the money back.</span>@endif</td><td class="right">{{ $money($before) }}</td></tr>
    @if($paper->gst !== 0)<tr><td>GST, payable by the supplier</td><td class="right">{{ $money($paper->gst) }}</td></tr>
    <tr><td><strong>Total with GST</strong></td><td class="right"><strong>{{ $money($before + $paper->gst) }}</strong></td></tr>@endif
    @if($paper->held !== 0)<tr><td>Held back for the Australian Taxation Office, because no ABN was given</td><td class="right">{{ $money(-$paper->held) }}</td></tr>@endif
    <tr class="big"><td>{{ $paper->kind === 'adjustment' ? 'Came back to your wallet' : 'Paid to your account ending in '.$paper->data['bank'] }}</td><td class="right">{{ $money($paper->net) }}</td></tr>
</table>
@if($paper->gst !== 0)<p class="foot">Both sides are registered for GST. They agreed in writing that the recipient makes the tax invoices for these rewards, and that the supplier does not. The GST shown is payable by the supplier.</p>
@else<p class="foot soft">This is not a tax invoice. No GST is in this amount.@if($from['statement'] === 'hobby') The supplier signed that this is a hobby or private.@endif</p>@endif
<p class="soft">Keep this paper for five years.</p>
</body>
</html>
