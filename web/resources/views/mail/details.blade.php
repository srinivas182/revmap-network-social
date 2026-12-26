@foreach ($letter->lines as $line)
<p style="margin:0 0 14px">{!! nl2br(e($line)) !!}</p>
@endforeach
@foreach ($letter->items as $item)
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 14px;border:1px solid #dbe4f0;border-radius:12px"><tr>
@if ($item['photo'] ?? null)
<td width="150" style="padding:10px 0 10px 10px"><img src="{{ $item['photo'] }}" width="140" height="94" alt="" style="display:block;border:0;border-radius:8px;object-fit:cover"></td>
@endif
<td style="padding:12px 14px"><a href="{{ $item['link'] }}" style="color:#0a58ca;font-weight:700;text-decoration:none">{{ $item['title'] }}</a><br>{{ $item['text'] }}</td>
</tr></table>
@endforeach
@if ($letter->code)
<p style="margin:20px 0;padding:18px;background:#e8f0fe;border-radius:12px;text-align:center;font-size:34px;font-weight:700;letter-spacing:9px;color:#0a58ca">{{ $letter->code }}</p>
@endif
@if ($letter->button && $letter->link)
<table role="presentation" cellpadding="0" cellspacing="0" style="margin:22px 0"><tr><td bgcolor="#0b6cf0" align="center" style="border-radius:8px;mso-padding-alt:15px 26px"><a href="{{ $letter->link }}" style="color:#ffffff;text-decoration:none;padding:15px 26px;display:inline-block;font-weight:700">{{ $label ?? $letter->button }}</a></td></tr></table>
@endif
@if ($letter->signature)
@include('mail.signature', ['one' => $letter->signature])
@endif
@if ($letter->note)
<p style="margin:18px 0 0;color:#4b5563;font-size:15px">{{ $letter->note }}</p>
@endif
