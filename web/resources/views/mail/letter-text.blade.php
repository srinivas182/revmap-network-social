@if ($blocks)
@foreach ($blocks as $one)
@if ($one['type'] === 'details')
@include('mail.details-text', ['label' => $one['label'] ?? null])
@elseif ($one['type'] === 'button')
{!! $one['label'] ?? 'Open' !!}: {!! App\Modules\Messages\Blocks::link((string) ($one['link'] ?? '/')) !!}

@elseif (! empty($one['text']))
{!! App\Modules\Messages\Blocks::plain(App\Modules\Messages\Blocks::fill($one['text'], $letter, $company)) !!}

@endif
@endforeach
@else
{!! $letter->title !!}

Hi {!! $letter->firstName !!},

@include('mail.details-text', ['label' => null])
@endif
@if ($letter->stop)
Stop these emails: {!! $letter->stop !!}

@endif
{!! $address !!}
