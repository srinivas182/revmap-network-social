{{ $letter->title }}

Hi {{ $letter->firstName }},

@foreach ($letter->lines as $line)
{{ $line }}

@endforeach
@if ($letter->code)
Your code: {{ $letter->code }}

@endif
@if ($letter->button && $letter->link)
{{ $letter->button }}: {{ $letter->link }}

@endif
@if ($letter->note)
{{ $letter->note }}

@endif
{{ $address }}
