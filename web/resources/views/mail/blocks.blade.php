@php use App\Modules\Messages\Blocks; @endphp
@foreach ($blocks as $one)
@php $words = Blocks::fill((string) ($one['text'] ?? ''), $letter, $company); @endphp
@switch($one['type'])
@case('heading')
<h1 style="font-size:25px;line-height:1.25;margin:0 0 14px;font-weight:700">{{ $words }}</h1>
@break
@case('text')
<p style="margin:0 0 14px">{{ Blocks::html($words) }}</p>
@break
@case('list')
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 14px">@foreach (array_filter(array_map(trim(...), explode("\n", $words))) as $line)<tr><td width="26" valign="top" style="padding:3px 0;color:#0b6cf0;font-weight:700">&#10003;</td><td style="padding:3px 0">{{ Blocks::html($line) }}</td></tr>@endforeach</table>
@break
@case('box')
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:4px 0 18px"><tr><td bgcolor="#e8f0fe" style="background:#e8f0fe;border-radius:12px;padding:16px 18px">{{ Blocks::html($words) }}</td></tr></table>
@break
@case('picture')
@if (! empty($one['link']))<a href="{{ Blocks::link($one['link']) }}">@endif<img src="{{ url($one['src'] ?? '') }}" width="520" alt="{{ $one['alt'] ?? '' }}" style="display:block;border:0;width:100%;max-width:520px;height:auto;border-radius:12px;margin:4px 0 18px">@if (! empty($one['link']))</a>@endif

@break
@case('button')
<table role="presentation" cellpadding="0" cellspacing="0" style="margin:8px 0 20px"><tr><td bgcolor="#0b6cf0" align="center" style="border-radius:8px;mso-padding-alt:15px 26px"><a href="{{ Blocks::link((string) ($one['link'] ?? '/')) }}" style="color:#ffffff;text-decoration:none;padding:15px 26px;display:inline-block;font-weight:700">{{ $one['label'] ?? 'Open' }}</a></td></tr></table>
@break
@case('line')
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:6px 0 20px"><tr><td style="border-top:1px solid #dbe4f0;font-size:1px;line-height:1px">&nbsp;</td></tr></table>
@break
@case('details')
@include('mail.details', ['label' => $one['label'] ?? null])
@break
@endswitch
@endforeach
