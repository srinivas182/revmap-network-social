@php
    $money = fn ($one): string => '$'.number_format((float) $one, fmod((float) $one, 1) === 0.0 ? 0 : 2);
    $facts = $home['facts'];
    $size = fn ($room): ?string => $room->long_m !== null && $room->wide_m !== null ? "{$room->long_m} x {$room->wide_m} m, {$room->area()} m²" : ($room->area() === null ? null : "{$room->area()} m²");
@endphp
<!doctype html>
<html lang="en-AU">
<head>
<meta charset="utf-8">
<title>Property Card, {{ $home['address'] }}</title>
<style>
@page { margin: 36px 42px 54px; }
body { font-family: "DejaVu Sans", sans-serif; font-size: 10.5px; color: #1b2430; line-height: 1.45; }
h1 { font-size: 23px; margin: 16px 0 2px; line-height: 1.2; } h2 { font-size: 16px; margin: 0 0 6px; }
table { width: 100%; border-collapse: collapse; } td, th { text-align: left; vertical-align: top; padding: 5px 8px 5px 0; border-bottom: 1px solid #dfe4ea; }
th { color: #5a6675; font-weight: normal; } .soft { color: #5a6675; } .none td { border: 0; padding: 0; } .right { text-align: right; }
.room { margin-top: 22px; } .shots td { border: 0; padding: 0 6px 8px 0; width: 33.3%; } .shots img { width: 100%; }
.keep { page-break-inside: avoid; } .foot { position: fixed; bottom: -32px; left: 0; right: 0; color: #5a6675; font-size: 8.5px; border-top: 1px solid #dfe4ea; padding-top: 5px; }
</style>
</head>
<body>
<div class="foot">Property Card of {{ $home['address'] }}, written by the owner on {{ $day }}. SRE has not checked it. It is not a valuation, and it does not promise that an insurer accepts a claim.</div>
<table class="none"><tr><td>@if ($logo)<img src="{{ $logo }}" alt="Social Real Estate" height="38">@endif</td><td class="right"><strong>{{ $owner }}</strong><br>{{ $day }}</td></tr></table>
<h1>{{ $home['address'] }}</h1>
<p class="soft" style="margin: 0 0 12px">Property Card: {{ $record->rooms->count() }} {{ Str::plural('room', $record->rooms->count()) }}, {{ $record->things->count() }} {{ Str::plural('thing', $record->things->count()) }}{{ $isPrivate && $paid > 0 ? ', '.$money($paid).' paid in all' : '' }}</p>
@if ($front)<img src="{{ $front }}" alt="" style="width: 100%; margin-bottom: 12px">@endif
<table>
@foreach ([
    'Type' => $facts['category'], 'Bedrooms, bathrooms, cars' => implode(', ', array_map(fn ($one) => $one ?? '-', [$facts['beds'], $facts['baths'], $facts['cars']])), 'House' => $record->house_m2 ? number_format($record->house_m2).' m²' : null, 'Land' => $facts['land_m2'] ? number_format($facts['land_m2']).' m²' : null,
    'Garden' => $record->garden, 'Hot water' => $record->hot_water ? $record->hot_water.($record->hot_water_count ? ", {$record->hot_water_count}" : '') : null, 'Solar' => $record->solar, 'Electricity' => $record->electricity, 'Gas' => $record->gas, 'Features' => implode(', ', $record->features) ?: null,
] as $label => $value)
@if ($value)<tr><th style="width: 30%">{{ $label }}</th><td>{{ $value }}</td></tr>@endif
@endforeach
</table>
@foreach ($record->rooms as $room)
@php
    $mine = $record->things->where('room_id', $room->id);
    $lines = array_filter(['Size' => $size($room), 'Ceiling height' => $room->ceiling_m ? "{$room->ceiling_m} m" : null, 'Floor' => $room->floor, 'Walls' => $room->walls, 'Ceiling' => $room->ceiling, 'Benchtop' => $room->bench, 'Heating and cooling' => $room->heating, 'Windows' => implode(', ', array_filter([$room->window_type, $room->window_cover, $room->window_size, $room->window_locks === true ? 'with locks' : null])) ?: null, 'Storage' => $room->storage]);
@endphp
@if ($lines !== [] || $mine->isNotEmpty() || ($pictures[$room->id] ?? []) !== [] || $room->extras !== [])
<div class="room {{ $mine->count() < 7 ? 'keep' : '' }}">
<div class="keep"><h2>{{ $room->title() }}</h2>
@if (($pictures[$room->id] ?? []) !== [])<table class="shots"><tr>@foreach ($pictures[$room->id] as $one)<td><img src="{{ $one }}" alt=""></td>@endforeach @for ($at = count($pictures[$room->id]); $at < 3; $at++)<td></td>@endfor</tr></table>@endif</div>
<table>@foreach ($lines as $label => $value)<tr><th style="width: 30%">{{ $label }}</th><td>{{ $value }}</td></tr>@endforeach @foreach ($room->extras as $one)<tr><th style="width: 30%">{{ $one['name'] }}</th><td>{{ $one['value'] }}</td></tr>@endforeach</table>
@if ($mine->isNotEmpty())
<table style="margin-top: 8px"><tr><th>What</th><th>Brand and model</th><th>Bought</th>@if ($isPrivate)<th>Serial number</th><th class="right">Paid</th>@endif</tr>
@foreach ($mine as $one)<tr class="keep"><td><strong>{{ $one->name }}</strong></td><td>{{ trim("{$one->brand} {$one->model}") ?: '-' }}@if ($one->power), {{ strtolower($one->power) }}@endif</td><td>{{ $one->bought_on?->format('M Y') ?? '-' }}@if ($one->receipt_id)<br><span class="soft">has a receipt</span>@endif</td>@if ($isPrivate)<td>{{ $one->serial ?? '-' }}</td><td class="right">{{ $one->paid === null ? '-' : $money($one->paid) }}</td>@endif</tr>@endforeach</table>
@endif
</div>
@endif
@endforeach
@php($loose = $record->things->whereNull('room_id'))
@if ($loose->isNotEmpty())<div class="room"><h2>Other things</h2><table>@foreach ($loose as $one)<tr><td><strong>{{ $one->name }}</strong></td><td>{{ trim("{$one->brand} {$one->model}") ?: '-' }}</td>@if ($isPrivate)<td>{{ $one->serial ?? '-' }}</td><td class="right">{{ $one->paid === null ? '-' : $money($one->paid) }}</td>@endif</tr>@endforeach</table></div>@endif
</body>
</html>
