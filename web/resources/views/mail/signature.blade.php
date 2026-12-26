<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:26px 0 6px"><tr><td style="padding:0 0 12px">{{ $one['closing'] }},</td></tr>
<tr><td style="border-top:3px solid {{ $one['look'] === 'plain' ? '#dbe4f0' : $one['colour'] }};padding:16px 0 0">
<table role="presentation" cellpadding="0" cellspacing="0"><tr>
@if ($one['look'] === 'photo' && $one['photo'])
<td width="92" valign="top" style="padding:0 16px 0 0"><img src="{{ $one['photo'] }}" width="80" height="80" alt="" style="display:block;border:0;border-radius:40px;object-fit:cover"></td>
@elseif ($one['look'] === 'brand' && $one['logo'])
<td valign="middle" bgcolor="{{ $one['colour'] }}" style="padding:12px 16px;border-radius:10px;background:{{ $one['colour'] }}"><img src="{{ $one['logo'] }}" height="38" alt="{{ $one['agency'] }}" style="display:block;border:0"></td><td width="16"></td>
@endif
<td valign="top" style="font-size:15px;line-height:1.5"><strong style="font-size:18px">{{ $one['name'] }}</strong><br><span style="color:#4b5563">{{ implode(', ', array_filter([$one['title'], $one['agency']])) }}</span>
@if ($one['line'])
<br><em style="color:#4b5563">{{ $one['line'] }}</em>
@endif
<br>@if ($one['phone'])<a href="tel:{{ preg_replace('/[^0-9+]/', '', $one['phone']) }}" style="color:#1f2937;text-decoration:none">{{ $one['phone'] }}</a> &nbsp;|&nbsp; @endif<a href="mailto:{{ $one['email'] }}" style="color:#0a58ca;text-decoration:none">{{ $one['email'] }}</a>
@if ($one['address'])
<br><span style="color:#4b5563">{{ $one['address'] }}</span>
@endif
@if ($one['links'] !== [] || $one['calendar'])
<br>@foreach ($one['links'] as $key => $link)<a href="{{ $link }}" style="color:#0a58ca;text-decoration:none;font-weight:600">{{ ['website' => 'Website', 'facebook' => 'Facebook', 'instagram' => 'Instagram', 'linkedin' => 'LinkedIn', 'youtube' => 'YouTube', 'tiktok' => 'TikTok'][$key] ?? $key }}</a>@if (! $loop->last || $one['calendar']) &nbsp;&middot;&nbsp; @endif
@endforeach
@if ($one['calendar'])<a href="{{ $one['calendar'] }}" style="color:#0a58ca;text-decoration:none;font-weight:600">Book a time with me</a>@endif
@endif
</td></tr></table></td></tr></table>
