<!doctype html>
<html lang="en-AU">
<head><meta charset="utf-8"><meta name="format-detection" content="telephone=no,date=no,address=no"><!--[if mso]><style>*{font-family:Arial,sans-serif!important}</style><![endif]--><meta name="viewport" content="width=device-width"><meta name="color-scheme" content="light"><title>{{ $subject }}</title></head>
@php($house = $letter->house)
<body style="margin:0;background:#f4f7fb;font-family:Silka,Helvetica,Arial,sans-serif;color:#1f2937;font-size:16px;line-height:1.55">
<div style="display:none;max-height:0;overflow:hidden">{{ $glance }}</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:28px 14px">
<!--[if mso]><table role="presentation" width="580" cellpadding="0" cellspacing="0"><tr><td><![endif]-->
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="#ffffff" style="max-width:580px;background:#ffffff;border-radius:16px;overflow:hidden">
<tr><td style="padding:22px 30px 18px">@if ($house['logo'])<img src="{{ $house['logo'] }}" height="46" alt="{{ $house['company'] }}" style="display:block;border:0;height:46px;width:auto;max-width:240px">@else<strong style="font-size:20px">{{ $house['company'] }}</strong>@endif</td></tr>
<tr><td bgcolor="{{ $house['colour'] }}" align="center" style="background:{{ $house['colour'] }};color:#ffffff;padding:30px 24px;font-size:25px;line-height:1.25;font-weight:700">{{ $letter->title }}</td></tr>
<tr><td style="padding:26px 30px 30px">
<p style="margin:0 0 14px">Hi {{ $letter->firstName }},</p>
@if ($house['own'])
@include('mail.details', ['label' => null, 'letter' => new App\Modules\Messages\Contracts\Letter('', '', '', $letter->lines, button: $letter->button, link: $letter->link, items: $letter->items)])
<p style="margin:0 0 14px;padding:12px 16px;background:#f4f7fb;border-radius:10px">{{ $house['own'] }}</p>
@if ($letter->signature)
@include('mail.signature', ['one' => $letter->signature])
@endif
@else
@include('mail.details', ['label' => null])
@endif
</td></tr>
<tr><td bgcolor="#eef2f8" style="background:#eef2f8;color:#4b5563;padding:16px 30px;font-size:13px;line-height:1.5">Sent by {{ $house['company'] }}@if ($house['abn']), ABN {{ $house['abn'] }}@endif, with Social Real Estate.@if ($letter->replyTo) Write to {{ $letter->replyTo }}.@endif
@if ($letter->stop)<br><a href="{{ $letter->stop }}" style="color:#4b5563">Stop these emails</a>@endif</td></tr>
</table>
<!--[if mso]></td></tr></table><![endif]-->
@if ($house['pixel'])<img src="{{ $house['pixel'] }}" width="1" height="1" alt="" style="display:block;border:0">@endif
</td></tr></table>
</body>
</html>
