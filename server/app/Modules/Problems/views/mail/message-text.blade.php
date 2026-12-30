{!! $label !!}: {!! $content->title !!}

{!! $content->summary !!}
@if ($content->facts !== [])

@foreach ($content->facts as $fact)
{!! $fact['label'] !!}: {!! $fact['value'] !!}
@endforeach
@endif
@foreach ($content->items as $item)

{!! __('notifications.severity.'.$item['severity']) !!}: {!! $item['title'] !!}
{!! $item['place'] !!}, {!! $item['note'] !!}
{!! $item['url'] !!}
@endforeach
@if ($content->url !== null)

{!! __($content->problemId === null ? 'notifications.open_list' : 'notifications.open') !!}:
{!! $content->url !!}
@endif

{!! __('notifications.footer', ['product' => $productName]) !!}
