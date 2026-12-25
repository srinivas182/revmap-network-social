<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Record of offers {{ $round->id }}</title>
<style>
body { font-family: "DejaVu Sans", sans-serif; font-size: 11px; color: #1c2430; }
h1 { font-size: 20px; margin: 14px 0 2px; } h2 { font-size: 14px; margin: 20px 0 6px; }
table { width: 100%; border-collapse: collapse; } td, th { text-align: left; vertical-align: top; padding: 5px 6px 5px 0; border-bottom: 1px solid #dfe4ea; }
.soft { color: #5a6675; } .right { text-align: right; }
</style>
</head>
<body>
@php($when = fn ($at) => $at->setTimezone($home->zone)->format('j M Y, g:i:s a'))
@if ($logo)<img src="{{ $logo }}" alt="Social Real Estate" height="42">@endif
<h1>Record of offers</h1>
<p>{{ $home->fullAddress }}<br><span class="soft">Round {{ $round->id }}. All times by the clock where the home is ({{ $home->zone }}). Made {{ $when(now()) }}.</span></p>
<h2>The rules every buyer read</h2>
<ul>@foreach ($rules as $rule)<li>{{ $rule }}</li>@endforeach</ul>
<h2>Offers</h2>
<table>
<tr><th>Buyer</th><th>When</th><th class="right">Price</th><th>Terms</th></tr>
@forelse ($round->offers as $offer)
@foreach ($offer->versions as $version)
<tr><td>{{ $loop->first ? $offer->number.'. '.$offer->name() : '' }}</td><td>{{ $when($version->at) }}</td><td class="right">{{ \App\Modules\Offers\Version::money($version->price) }}</td><td>{{ \Illuminate\Support\Str::after($version->inWords(), ', ') }}@if ($version->words)<br><span class="soft">{{ $version->words }}</span>@endif</td></tr>
@endforeach
@empty
<tr><td colspan="4">Nobody offered.</td></tr>
@endforelse
</table>
<h2>Everything that happened</h2>
<table>
<tr><th>When</th><th>Who</th><th>What</th></tr>
@foreach ($round->steps as $step)
<tr><td style="width: 130px">{{ $when($step->at) }}</td><td style="width: 60px">{{ $who[$step->who] ?? $step->who }}</td><td>{{ $step->words }}</td></tr>
@endforeach
</table>
<p class="soft">Lines are added and never changed. An offer here is not a contract.</p>
</body>
</html>
