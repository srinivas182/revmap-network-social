<!doctype html>
<html lang="en-AU" xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office">
<head><meta charset="utf-8"><meta name="format-detection" content="telephone=no,date=no,address=no"><!--[if mso]><style>*{font-family:Arial,sans-serif!important}</style><![endif]--><meta name="viewport" content="width=device-width"><meta name="color-scheme" content="light"><title>{{ $subject }}</title></head>
<body style="margin:0;background:#f4f7fb;font-family:Silka,Helvetica,Arial,sans-serif;color:#1f2937;font-size:16px;line-height:1.55">
<div style="display:none;max-height:0;overflow:hidden">{{ $glance }}</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:28px 14px">
<!--[if mso]><table role="presentation" width="580" cellpadding="0" cellspacing="0"><tr><td><![endif]-->
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="#ffffff" style="max-width:580px;background:#ffffff;border-radius:16px;overflow:hidden">
<tr><td align="center" bgcolor="#1f3fae" style="background:#1f3fae;color:#ffffff;padding:26px 30px 24px;text-align:center"><img src="{{ asset('brand/email-logo-light.png') }}" width="150" height="48" alt="{{ $company }}" style="display:inline-block;border:0;color:#ffffff;font-size:20px;font-weight:700">
@unless ($blocks)<h1 style="font-size:23px;line-height:1.3;margin:16px 0 0;font-weight:700;color:#ffffff">{{ $letter->title }}</h1>@endunless</td></tr>
<tr><td style="padding:28px 30px 30px">
@if ($blocks)
@include('mail.blocks')
@else
<p style="margin:0 0 14px">Hi {{ $letter->firstName }},</p>
@include('mail.details', ['label' => null])
@endif
@if ($letter->stop)
<p style="margin:18px 0 0;font-size:15px"><a href="{{ $letter->stop }}" style="color:#4b5563">Stop these emails</a></p>
@endif
</td></tr>
<tr><td align="center" bgcolor="#1f3fae" style="background:#1f3fae;color:#ffffff;padding:18px 30px;font-size:14px;line-height:1.5;text-align:center"><strong>{{ $company }}</strong>@unless ($letter->replyTo)<br>This email comes by itself. Please do not answer it.@endunless<br>{{ $address }}@if ($support)<br>Need help? <a href="mailto:{{ $support }}" style="color:#ffffff">{{ $support }}</a>@endif</td></tr>
</table>
<!--[if mso]></td></tr></table><![endif]-->
</td></tr></table>
</body>
</html>
