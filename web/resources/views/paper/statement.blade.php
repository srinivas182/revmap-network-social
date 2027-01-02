@php
    $money = fn (int $cents): string => ($cents < 0 ? '-' : '').'$'.number_format(abs($cents) / 100, 2);
    $day = fn (string $at): string => \Carbon\CarbonImmutable::parse($at)->setTimezone('Australia/Melbourne')->format('j M Y');
@endphp
<!doctype html>
<html lang="en-AU">
<head>
<meta charset="utf-8">
<title>Statement {{ $statement->period->label }}</title>
<style>
    @page { margin: 42px 48px 60px; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 11px; line-height: 1.5; color: #111826; }
    table { width: 100%; border-collapse: collapse; }
    td, th { vertical-align: top; text-align: left; padding: 0; }
    .soft { color: #4b5563; }
    .right { text-align: right; white-space: nowrap; }
    h1 { font-size: 24px; margin: 26px 0 2px; }
    .sum { width: 60%; margin-top: 18px; }
    .sum td { padding: 4px 0; }
    .big td { font-size: 14px; font-weight: bold; border-top: 2px solid #111826; padding-top: 7px; }
    .lines { margin-top: 26px; }
    .lines th { border-bottom: 2px solid #111826; padding: 6px 8px 6px 0; }
    .lines td { border-bottom: 1px solid #dde3ee; padding: 8px 8px 8px 0; }
    .foot { margin-top: 22px; }
</style>
</head>
<body>
<table><tr>
    <td>@if($logo)<img src="{{ $logo }}" alt="Social Real Estate" style="height: 40px">@else<strong style="font-size: 18px">Social Real Estate</strong>@endif</td>
    <td class="right soft">{{ $seller['name'] }}@if($seller['abn'])<br>ABN {{ $seller['abn'] }}@endif @if($seller['email'])<br>{{ $seller['email'] }}@endif</td>
</tr></table>
<h1>Statement</h1>
<span class="soft">{{ $statement->period->label }}@if(! $statement->period->isOver()), until today @endif</span>
<p><strong>{{ $user->name }}</strong><br>{{ $user->email }}</p>
<table class="sum">
    <tr><td>Available at the start</td><td class="right">{{ $money($statement->open) }}</td></tr>
    @foreach($statement->sums as $name => $cents)<tr><td>{{ $name }}</td><td class="right">{{ $money($cents) }}</td></tr>@endforeach
    <tr class="big"><td>Available at the end</td><td class="right">{{ $money($statement->close) }}</td></tr>
</table>
<table class="lines">
    <tr><th>Date</th><th>What</th><th class="right">Amount</th><th class="right">Available</th></tr>
    @forelse($statement->rows as $row)<tr><td class="soft" style="white-space: nowrap">{{ $day($row['at']) }}<br>{{ $row['number'] }}</td><td><strong>{{ $row['title'] }}</strong><br>{{ $row['words'] }}@foreach($row['why'] as $why)<br><span class="soft">{{ $why }}</span>@endforeach</td><td class="right">{{ $money($row['cents']) }}</td><td class="right">{{ $money($row['left']) }}</td></tr>
    @empty<tr><td colspan="4">Nothing happened in this time.</td></tr>@endforelse
</table>
<p class="foot soft">Rewards that are pending or being checked are not on this statement. This is not a tax invoice.</p>
</body>
</html>
