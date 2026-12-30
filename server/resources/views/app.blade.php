@php($nonce = Illuminate\Support\Facades\Vite::cspNonce())
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="same-origin">
    @if ($nonce !== null)
    <meta property="csp-nonce" nonce="{{ $nonce }}">
    @endif
    <title>{{ config('monitor.product.name') }}</title>
    <link rel="icon" type="image/svg+xml" href="/status/ok.svg">
    <script @if ($nonce !== null) nonce="{{ $nonce }}" @endif>
        (function () {
            var choice = null;
            try {
                choice = localStorage.getItem('theme');
            } catch (error) {
                choice = null;
            }
            var systemIsDark = matchMedia('(prefers-color-scheme: dark)').matches;
            var isDark = choice === 'dark' || (choice !== 'light' && systemIsDark);
            document.documentElement.dataset.theme = isDark ? 'dark' : 'light';
        })();
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.ts'])
</head>
<body>
    <div id="app" data-product="{{ config('monitor.product.name') }}"></div>
</body>
</html>
