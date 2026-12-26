<!doctype html>
<html lang="en-AU" xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office">
<head><meta charset="utf-8"><meta name="format-detection" content="telephone=no,date=no,address=no"><!--[if mso]><style>*{font-family:Arial,sans-serif!important}</style><![endif]--><meta name="viewport" content="width=device-width"><meta name="color-scheme" content="light"><title>{{ $letter->subject }}</title></head>
<body style="margin:0;background:#f4f7fb;font-family:Silka,Helvetica,Arial,sans-serif;color:#1f2937;font-size:16px;line-height:1.55">
<div style="display:none;max-height:0;overflow:hidden">{{ $letter->lines[0] ?? $letter->title }}</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:28px 14px">
<!--[if mso]><table role="presentation" width="580" cellpadding="0" cellspacing="0"><tr><td><![endif]-->
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="#ffffff" style="max-width:580px;background:#ffffff;border-radius:16px;overflow:hidden">
<tr><td style="padding:24px 30px 0"><img src="{{ asset('brand/email-logo.png') }}" width="166" height="46" alt="{{ $company }}" style="display:block;border:0"></td></tr>
<tr><td style="padding:22px 30px 30px">
<h1 style="font-size:25px;line-height:1.25;margin:0 0 14px;font-weight:700">{{ $letter->title }}</h1>
<p style="margin:0 0 14px">Hi {{ $letter->firstName }},</p>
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
<table role="presentation" cellpadding="0" cellspacing="0" style="margin:22px 0"><tr><td bgcolor="#0b6cf0" align="center" style="border-radius:8px;mso-padding-alt:15px 26px"><a href="{{ $letter->link }}" style="color:#ffffff;text-decoration:none;padding:15px 26px;display:inline-block;font-weight:700">{{ $letter->button }}</a></td></tr></table>
@endif
@if ($letter->signature)
@include('mail.signature', ['one' => $letter->signature])
@endif
@if ($letter->note)
<p style="margin:18px 0 0;color:#4b5563;font-size:15px">{{ $letter->note }}</p>
@endif
@if ($letter->stop)
<p style="margin:18px 0 0;font-size:15px"><a href="{{ $letter->stop }}" style="color:#4b5563">Stop these emails</a></p>
@endif
</td></tr>
<tr><td bgcolor="#1c7d5c" style="background:#1c7d5c;color:#ffffff;padding:18px 30px;font-size:14px;line-height:1.5"><strong>Real estate, by word of mouth.</strong><br>{{ $address }}@if ($support)<br>Need help? <a href="mailto:{{ $support }}" style="color:#ffffff">{{ $support }}</a>@endif</td></tr>
</table>
<!--[if mso]></td></tr></table><![endif]-->
</td></tr></table>
</body>
</html>
