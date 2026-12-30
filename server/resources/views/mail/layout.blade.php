@php
    $font = "font-family: 'Segoe UI', -apple-system, BlinkMacSystemFont, Roboto, 'Helvetica Neue', Arial, sans-serif;";
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $language) }}" xmlns="http://www.w3.org/1999/xhtml" xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office">
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <meta name="supported-color-schemes" content="light dark">
    <meta name="format-detection" content="telephone=no, date=no, address=no, email=no, url=no">
    <meta name="x-apple-disable-message-reformatting">
    <title>{{ $title }}</title>
    <!--[if mso]>
    <xml><o:OfficeDocumentSettings><o:AllowPNG/><o:PixelsPerInch>96</o:PixelsPerInch></o:OfficeDocumentSettings></xml>
    <style>table { border-collapse: collapse; } td, p, h1, a, span { font-family: 'Segoe UI', Arial, sans-serif !important; }</style>
    <![endif]-->
    <style>
        :root { color-scheme: light dark; supported-color-schemes: light dark; }
        table { border-spacing: 0; }
        a { text-decoration: none; }
        @media (max-width: 480px) {
            .page { padding: 20px 10px !important; }
            .card { padding: 26px 20px !important; }
            .fact-label, .fact-value { display: block !important; width: auto !important; }
            .fact-label { padding-bottom: 0 !important; }
            .fact-value { padding-top: 2px !important; border-top: 0 !important; }
            .button, .button a { display: block !important; text-align: center !important; }
            .button-table { width: 100% !important; }
        }
        @media (prefers-color-scheme: dark) {
            .backdrop { background-color: #08090c !important; }
            .card { background-color: #16191f !important; border-color: #232832 !important; }
            .strong { color: #eef0f4 !important; }
            .soft { color: #a7aebb !important; }
            .line { border-color: #232832 !important; }
            .link { color: #8db1ff !important; }
            .button { background-color: #2f69f0 !important; }
            .tone-critical { color: #ff7a70 !important; }
            .tone-warning { color: #f6bd52 !important; }
            .tone-good { color: #4fcf96 !important; }
            .tone-neutral { color: #8db1ff !important; }
        }
        [data-ogsc] .strong { color: #eef0f4 !important; }
        [data-ogsc] .soft { color: #a7aebb !important; }
        [data-ogsc] .link { color: #8db1ff !important; }
        [data-ogsb] .backdrop { background-color: #08090c !important; }
        [data-ogsb] .card { background-color: #16191f !important; }
    </style>
</head>
<body class="backdrop" style="margin: 0; padding: 0; width: 100%; background-color: #eeeff2; -webkit-text-size-adjust: 100%; -ms-text-size-adjust: 100%;">
<div style="display: none; max-height: 0; overflow: hidden; mso-hide: all; font-size: 1px; line-height: 1px; color: #eeeff2;">{{ $preview }}{!! str_repeat('&#847;&zwnj;&nbsp;', 60) !!}</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#eeeff2" class="backdrop" style="background-color: #eeeff2;">
    <tr>
        <td class="page" align="center" style="padding: 36px 16px;">
            <!--[if mso]><table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" align="center"><tr><td><![endif]-->
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width: 600px; table-layout: fixed;">
                <tr>
                    <td class="strong" align="left" style="padding: 0 4px 16px; font-size: 15px; line-height: 20px; mso-line-height-rule: exactly; font-weight: 600; color: #11141b; {{ $font }}">{{ $productName }}</td>
                </tr>
                <tr>
                    <td class="card" align="left" bgcolor="#ffffff" style="padding: 32px; background-color: #ffffff; border: 1px solid #dcdfe5; border-radius: 12px; {{ $font }}">
                        @yield('content')
                    </td>
                </tr>
                <tr>
                    <td class="soft" align="left" style="padding: 18px 4px 0; font-size: 12px; line-height: 18px; mso-line-height-rule: exactly; color: #505867; {{ $font }}">{{ $footer }}</td>
                </tr>
            </table>
            <!--[if mso]></td></tr></table><![endif]-->
        </td>
    </tr>
</table>
</body>
</html>
