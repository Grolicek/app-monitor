@extends('mail.layout', ['title' => $label.': '.$content->title, 'preview' => $content->summary, 'language' => $content->locale, 'footer' => __('notifications.footer', ['product' => $productName])])

@php
    $toneColors = ['critical' => '#c4201c', 'warning' => '#8a5200', 'good' => '#10794f', 'neutral' => '#1650dc'];
    $toneColor = $toneColors[$tone];
    $font = "font-family: 'Segoe UI', -apple-system, BlinkMacSystemFont, Roboto, 'Helvetica Neue', Arial, sans-serif;";
@endphp

@section('content')
<p class="tone-{{ $tone }}" style="margin: 0 0 8px; font-size: 14px; line-height: 20px; mso-line-height-rule: exactly; font-weight: 600; color: {{ $toneColor }};">{{ $label }}</p>
<h1 class="strong" style="margin: 0 0 12px; font-size: 20px; line-height: 28px; mso-line-height-rule: exactly; font-weight: 600; color: #11141b; word-break: break-word;">{{ $content->title }}</h1>
<p class="soft" style="margin: 0; font-size: 15px; line-height: 23px; mso-line-height-rule: exactly; color: #505867;">{{ $content->summary }}</p>

@if ($content->facts !== [])
    <div style="height: 24px; font-size: 24px; line-height: 24px; mso-line-height-rule: exactly;">&nbsp;</div>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
        @foreach ($content->facts as $fact)
            <tr>
                <td class="soft fact-label line" valign="top" width="140" style="padding: 9px 12px 9px 0; border-top: 1px solid #e6e8ec; font-size: 14px; line-height: 20px; mso-line-height-rule: exactly; color: #505867; {{ $font }}">{{ $fact['label'] }}</td>
                <td class="strong fact-value line" valign="top" style="padding: 9px 0; border-top: 1px solid #e6e8ec; font-size: 14px; line-height: 20px; mso-line-height-rule: exactly; color: #11141b; word-break: break-word; {{ $font }}">{{ $fact['value'] }}</td>
            </tr>
        @endforeach
    </table>
@endif

@if ($content->items !== [])
    <div style="height: 24px; font-size: 24px; line-height: 24px; mso-line-height-rule: exactly;">&nbsp;</div>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
        @foreach ($content->items as $item)
            <tr>
                <td class="line" valign="top" style="padding: 14px 0; border-top: 1px solid #e6e8ec; {{ $font }}">
                    <a class="strong" href="{{ $item['url'] }}" style="font-size: 15px; line-height: 22px; mso-line-height-rule: exactly; font-weight: 600; color: #11141b; word-break: break-word;">{{ $item['title'] }}</a>
                    <p class="soft" style="margin: 2px 0 0; font-size: 13px; line-height: 20px; mso-line-height-rule: exactly; color: #505867;"><span class="tone-{{ $item['severity'] }}" style="font-weight: 600; color: {{ $toneColors[$item['severity']] ?? $toneColors['neutral'] }};">{{ __('notifications.severity.'.$item['severity']) }}</span> &nbsp;{{ $item['place'] }}, {{ $item['note'] }}</p>
                </td>
            </tr>
        @endforeach
    </table>
@endif

@if ($content->url !== null)
    @include('mail.button', ['url' => $content->url, 'text' => __($content->problemId === null ? 'notifications.open_list' : 'notifications.open')])
@endif
@endsection
