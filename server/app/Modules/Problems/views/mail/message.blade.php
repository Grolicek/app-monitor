<!doctype html>
<html lang="{{ $content->locale }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <meta name="supported-color-schemes" content="light dark">
    <meta name="format-detection" content="telephone=no, date=no, address=no, email=no">
    <title>{{ $label }}: {{ $content->title }}</title>
    <style>
        :root { color-scheme: light dark; supported-color-schemes: light dark; }
        a { text-decoration: none; }
        @media (max-width: 480px) {
            .page { padding: 16px 8px !important; }
            .card { padding: 24px 20px !important; }
            .fact-label, .fact-value { display: block !important; width: auto !important; }
            .fact-label { padding-bottom: 0 !important; border-bottom: 0 !important; }
            .fact-value { padding-top: 2px !important; }
        }
        @media (prefers-color-scheme: dark) {
            .backdrop, .page { background-color: #15181c !important; }
            .card { background-color: #1e2227 !important; border-color: #30363d !important; }
            .strong { color: #f0f3f6 !important; }
            .soft { color: #a5afba !important; }
            .line { border-color: #30363d !important; }
            .button { background-color: #f0f3f6 !important; }
            .button a { color: #15181c !important; }
            .tone-critical { color: #ff8a80 !important; }
            .tone-warning { color: #f2b75c !important; }
            .tone-good { color: #6fcf97 !important; }
            .tone-neutral { color: #8ab8f0 !important; }
        }
        [data-ogsc] .strong { color: #f0f3f6 !important; }
        [data-ogsc] .soft { color: #a5afba !important; }
        [data-ogsb] .backdrop, [data-ogsb] .page { background-color: #15181c !important; }
        [data-ogsb] .card { background-color: #1e2227 !important; }
    </style>
</head>
@php
    $toneColors = ['critical' => '#b3261e', 'warning' => '#8f5700', 'good' => '#1b7340', 'neutral' => '#2458a6'];
    $toneColor = $toneColors[$tone];
    $font = "font-family: -apple-system, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;";
@endphp
<body class="backdrop" style="margin: 0; padding: 0; background-color: #f4f5f7; -webkit-text-size-adjust: 100%;">
<div style="display: none; max-height: 0; overflow: hidden;">{{ $content->summary }}</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
    <tr>
        <td class="page" align="center" style="padding: 32px 16px; background-color: #f4f5f7;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width: 600px;">
                <tr>
                    <td class="card" align="left" style="padding: 32px; background-color: #ffffff; border: 1px solid #dfe3e8; border-radius: 8px; {{ $font }}">
                        <p class="tone-{{ $tone }}" style="margin: 0 0 8px; font-size: 14px; line-height: 20px; font-weight: 600; color: {{ $toneColor }};">{{ $label }}</p>
                        <h1 class="strong" style="margin: 0 0 12px; font-size: 20px; line-height: 28px; font-weight: 600; color: #1b1f24; word-break: break-word;">{{ $content->title }}</h1>
                        <p class="soft" style="margin: 0; font-size: 15px; line-height: 23px; color: #57606a;">{{ $content->summary }}</p>

                        @if ($content->facts !== [])
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top: 24px;">
                                @foreach ($content->facts as $fact)
                                    <tr>
                                        <td class="soft fact-label line" valign="top" width="140" style="padding: 9px 12px 9px 0; border-top: 1px solid #e7eaee; font-size: 14px; line-height: 20px; color: #57606a; {{ $font }}">{{ $fact['label'] }}</td>
                                        <td class="strong fact-value line" valign="top" style="padding: 9px 0; border-top: 1px solid #e7eaee; font-size: 14px; line-height: 20px; color: #1b1f24; word-break: break-word; {{ $font }}">{{ $fact['value'] }}</td>
                                    </tr>
                                @endforeach
                            </table>
                        @endif

                        @if ($content->items !== [])
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top: 24px;">
                                @foreach ($content->items as $item)
                                    <tr>
                                        <td class="line" valign="top" style="padding: 14px 0; border-top: 1px solid #e7eaee; {{ $font }}">
                                            <a class="strong" href="{{ $item['url'] }}" style="font-size: 15px; line-height: 22px; font-weight: 600; color: #1b1f24; word-break: break-word;">{{ $item['title'] }}</a>
                                            <p class="soft" style="margin: 2px 0 0; font-size: 13px; line-height: 20px; color: #57606a;"><span class="tone-{{ $item['severity'] }}" style="font-weight: 600; color: {{ $toneColors[$item['severity']] ?? $toneColors['neutral'] }};">{{ __('notifications.severity.'.$item['severity']) }}</span> &nbsp;{{ $item['place'] }}, {{ $item['note'] }}</p>
                                        </td>
                                    </tr>
                                @endforeach
                            </table>
                        @endif

                        @if ($content->url !== null)
                            <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin-top: 28px;">
                                <tr>
                                    <td class="button" style="background-color: #1b1f24; border-radius: 6px;">
                                        <a href="{{ $content->url }}" style="display: inline-block; padding: 11px 20px; font-size: 15px; line-height: 20px; font-weight: 600; color: #ffffff; {{ $font }}">{{ __($content->problemId === null ? 'notifications.open_list' : 'notifications.open') }}</a>
                                    </td>
                                </tr>
                            </table>
                        @endif
                    </td>
                </tr>
                <tr>
                    <td align="left" class="soft" style="padding: 16px 4px 0; font-size: 12px; line-height: 18px; color: #57606a; {{ $font }}">{{ __('notifications.footer', ['product' => $productName]) }}</td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
