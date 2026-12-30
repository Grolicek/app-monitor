{!! $subject !!}

@foreach ($introLines as $line)
{!! $line !!}
@endforeach
@isset($actionUrl)

{!! $actionText !!}:
{!! $actionUrl !!}
@endisset
@if ($outroLines !== [])

@foreach ($outroLines as $line)
{!! $line !!}
@endforeach
@endif

{!! __('Sent by :product because of your account there.', ['product' => config('monitor.product.name')]) !!}
