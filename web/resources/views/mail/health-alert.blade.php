<!doctype html>
<html lang="en">
<body style="margin:0;background:#f4f7fb;font-family:Arial,sans-serif;color:#1f2937;font-size:16px;line-height:1.5">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:28px 14px">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:12px;overflow:hidden">
<tr><td style="background:#231f20;color:#ffffff;padding:18px 24px;font-weight:bold">Social Real Estate</td></tr>
<tr><td style="padding:24px">
<h1 style="font-size:22px;margin:0 0 10px">{{ $recovered ? 'Everything is working again' : 'Part of the platform needs attention' }}</h1>
<p style="margin:0 0 16px">{{ $recovered ? 'The last check found nothing down.' : 'Two checks in a row found a problem.' }}</p>
@foreach ($sample->checks as $check)
@if ($check['status'] !== 'ok' || $recovered)
<p style="margin:0;padding:10px 0;border-top:1px solid #e6ecf4"><strong>{{ $check['name'] }}</strong><br>{{ $check['message'] }}</p>
@endif
@endforeach
<p style="margin:20px 0 0"><a href="{{ url('/admin/health') }}" style="background:#0b6cf0;color:#ffffff;text-decoration:none;padding:13px 22px;border-radius:8px;display:inline-block;font-weight:bold">Open platform health</a></p>
</td></tr></table></td></tr></table>
</body>
</html>
