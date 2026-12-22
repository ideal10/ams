@extends('mail.layout')

@section('preheader'){{ __('El enlace vence en :count minutos.', ['count' => $expiresInMinutes]) }}@endsection

@section('badge'){{ __('Cuenta IDEAL.10') }}@endsection

@section('content')
    @include('mail.partials.intro', [
        'name' => $user->name,
        'intro' => __('Recibimos una solicitud para crear o cambiar la contraseña de su cuenta IDEAL.10 (:email), la que usa para ingresar a AMS y Financiero. Use el botón; el enlace vence en :count minutos.', ['email' => $user->email, 'count' => $expiresInMinutes]),
    ])

    @include('mail.partials.button', ['href' => $url, 'label' => $user->hasPassword() ? __('Cambiar mi contraseña') : __('Crear mi contraseña')])

    <tr>
        <td class="px" style="padding:24px 40px 0;">
            @include('mail.partials.notice', ['strong' => __('¿No lo pidió?'), 'text' => __('Ignore este correo: su contraseña no cambia y nadie puede cambiarla sin este enlace.')])
        </td>
    </tr>

    {{-- For mail clients that break the button. --}}
    <tr>
        <td class="px" style="padding:24px 40px 40px;">
            <p style="margin:0 0 6px;font-size:12px;line-height:18px;color:#64748b;">{{ __('¿El botón no funciona? Copie este enlace en su navegador:') }}</p>
            <a href="{{ $url }}" style="font-size:12px;line-height:18px;color:#059669;word-break:break-all;">{{ $url }}</a>
        </td>
    </tr>
@endsection

@section('after'){{ __('Recibió este correo porque alguien pidió crear o cambiar la contraseña de esta cuenta IDEAL.10.') }}@endsection
