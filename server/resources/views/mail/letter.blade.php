@extends('mail.layout', ['title' => $subject, 'preview' => $introLines[0] ?? $subject, 'language' => app()->getLocale(), 'productName' => config('monitor.product.name'), 'footer' => __('Sent by :product because of your account there.', ['product' => config('monitor.product.name')])])

@section('content')
<h1 class="strong" style="margin: 0 0 14px; font-size: 22px; line-height: 30px; mso-line-height-rule: exactly; font-weight: 600; color: #11141b; word-break: break-word;">{{ $subject }}</h1>
@foreach ($introLines as $line)
<p class="strong" style="margin: 0 0 10px; font-size: 15px; line-height: 24px; mso-line-height-rule: exactly; color: #11141b; word-break: break-word;">{{ $line }}</p>
@endforeach
@isset($actionUrl)
@include('mail.button', ['url' => $actionUrl, 'text' => $actionText])
@endisset
@if ($outroLines !== [] || isset($actionUrl))
<div style="height: 28px; font-size: 28px; line-height: 28px; mso-line-height-rule: exactly;">&nbsp;</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="table-layout: fixed;">
    <tr>
        <td class="line" style="padding: 20px 0 0; border-top: 1px solid #e6e8ec;">
            @foreach ($outroLines as $line)
            <p class="soft" style="margin: 0 0 8px; font-size: 13px; line-height: 20px; mso-line-height-rule: exactly; color: #505867;">{{ $line }}</p>
            @endforeach
            @isset($actionUrl)
            <!--[if !mso]><!-->
            <p class="soft" style="margin: 0; font-size: 13px; line-height: 20px; mso-line-height-rule: exactly; color: #505867;">{{ __('If the button does not work, open this address:') }}<br><a class="link" href="{{ $actionUrl }}" style="color: #1650dc; word-break: break-all;">{{ $actionUrl }}</a></p>
            <!--<![endif]-->
            @endisset
        </td>
    </tr>
</table>
@endif
@endsection
