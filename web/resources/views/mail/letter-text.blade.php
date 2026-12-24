{!! $letter->title !!}

Hi {!! $letter->firstName !!},

@foreach ($letter->lines as $line)
{!! $line !!}

@endforeach
@foreach ($letter->items as $item)
{!! $item['title'] !!}
{!! $item['text'] !!}
{!! $item['link'] !!}

@endforeach
@if ($letter->code)
Your code: {!! $letter->code !!}

@endif
@if ($letter->button && $letter->link)
{!! $letter->button !!}: {!! $letter->link !!}

@endif
@if ($letter->note)
{!! $letter->note !!}

@endif
@if ($letter->stop)
Stop these emails: {!! $letter->stop !!}

@endif
{!! $address !!}
