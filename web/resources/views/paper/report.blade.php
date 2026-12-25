<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $sheet['title'] }}</title>
<style>
@page { margin: 36px 42px; }
body { font-family: "DejaVu Sans", sans-serif; font-size: 11px; color: #1b2430; line-height: 1.45; }
h1 { font-size: 22px; margin: 16px 0 2px; line-height: 1.2; } h2 { font-size: 14px; margin: 22px 0 8px; }
table { width: 100%; border-collapse: collapse; } td, th { text-align: left; vertical-align: top; padding: 6px 8px 6px 0; border-bottom: 1px solid #dfe4ea; }
th { color: #5a6675; font-weight: normal; } .soft { color: #5a6675; } .none td { border: 0; padding: 0; }
.numbers td { border: 1px solid #dfe4ea; padding: 9px 10px; } .numbers strong { font-size: 15px; }
.bar { height: 11px; background: #0b6cf0; } .track { background: #eef3fb; }
.keep { page-break-inside: avoid; }
</style>
</head>
<body>
<table class="none"><tr><td>@if ($logo)<img src="{{ $logo }}" alt="Social Real Estate" height="38">@endif</td><td style="text-align: right"><strong>{{ $sheet['by']['name'] ?? '' }}</strong><br>{{ $sheet['by']['agency'] ?? '' }}<br>{{ $sheet['by']['phone'] ?? '' }}</td></tr></table>
<h1>{{ $sheet['title'] }}</h1>
<p class="soft" style="margin: 0 0 14px">{{ $sheet['under'] }}. Made {{ \Carbon\CarbonImmutable::parse($sheet['day'])->format('j F Y') }}.</p>
@foreach (array_chunk($sheet['numbers'], 3) as $row)
<table class="numbers"><tr>@foreach ($row as $one)<td style="width: 33%"><span class="soft">{{ $one['label'] }}</span><br><strong>{{ $one['value'] }}</strong><br>{{ $one['note'] }}</td>@endforeach @for ($at = count($row); $at < 3; $at++)<td style="border: 0; width: 33%"></td>@endfor</tr></table>
@endforeach
@foreach ($sheet['parts'] as $part)
@if ($part['type'] === 'words')
<div class="keep"><h2>{{ $part['title'] }}</h2><p>{!! nl2br(e($part['text'])) !!}</p></div>
@elseif ($part['type'] === 'range')
@php([$from, $to] = [min($part['low'], ...$part['prices']), max($part['high'], ...$part['prices'])])
@php($at = fn ($price) => $to === $from ? 50 : round(($price - $from) * 100 / ($to - $from), 1))
<div class="keep"><h2>{{ $part['title'] }}</h2>
<table class="none"><tr><td style="width: {{ max(0.1, $at($part['low'])) }}%" class="track"><div style="height: 14px"></div></td><td style="width: {{ max(1, $at($part['high']) - $at($part['low'])) }}%; background: #0b6cf0"><div style="height: 14px"></div></td><td class="track"><div style="height: 14px"></div></td></tr></table>
<table class="none"><tr><td class="soft">Lowest sale used ${{ number_format(min($part['prices'])) }}</td><td style="text-align: center"><strong>${{ number_format($part['low']) }} to ${{ number_format($part['high']) }}</strong></td><td style="text-align: right" class="soft">Highest sale used ${{ number_format(max($part['prices'])) }}</td></tr></table></div>
@elseif ($part['type'] === 'table')
<h2>{{ $part['title'] }}</h2>
<table><tr>@foreach ($part['head'] as $head)<th>{{ $head }}</th>@endforeach</tr>@foreach ($part['rows'] as $row)<tr class="keep">@foreach ($row as $cell)<td>{{ $cell }}</td>@endforeach</tr>@endforeach</table>
@else
@php($most = max(1, ...array_map(fn ($one) => (int) $one, $part['values'])))
<h2>{{ $part['title'] }}</h2>
<table>@foreach ($part['values'] as $index => $value)<tr class="keep" @if (count($part['values']) > 14) style="font-size: 9px; line-height: 1" @endif><td style="width: 24%; padding: 3px 8px 3px 0">{{ $part['labels'][$index] }}</td><td style="padding: 3px 0"><div class="track"><div class="bar" style="width: {{ round($value * 100 / $most, 1) }}%"></div></div></td><td style="width: 18%; padding: 3px 0 3px 8px; text-align: right">{{ $part['unit'] ?? '' }}{{ number_format($value) }}</td></tr>@endforeach</table>
@endif
@endforeach
<div class="keep" style="margin-top: 22px">@foreach ($sheet['notes'] as $note)<p class="soft" style="margin: 0 0 4px">{{ $note }}</p>@endforeach</div>
</body>
</html>
