@extends('mail.layout')

@section('preheader'){{ __('El enlace vence en :count minutos.', ['count' => $expiresInMinutes]) }}@endsection

@section('badge'){{ __('Recuperar contraseña') }}@endsection

@section('content')
    @include('mail.partials.intro', [
        'name' => $user->name,
        'intro' => __('Recibimos una solicitud para restablecer la contraseña de tu cuenta :username en el panel de IDEAL.10. Elige una nueva con el botón:', ['username' => $user->username]),
    ])

    @include('mail.partials.button', ['href' => $url, 'label' => __('Elegir nueva contraseña')])

    <tr>
        <td align="center" class="px" style="padding:12px 40px 0;font-size:13px;color:#64748b;">
            {{ __('El enlace vence en :count minutos.', ['count' => $expiresInMinutes]) }}
        </td>
    </tr>

    <tr>
        <td class="px" style="padding:24px 40px 0;">
            @include('mail.partials.notice', ['strong' => __('¿No fuiste tú?'), 'text' => __('Ignora este correo: tu contraseña actual sigue funcionando y nadie puede cambiarla sin este enlace.')])
        </td>
    </tr>

    {{-- For mail clients that break the button. --}}
    <tr>
        <td class="px" style="padding:24px 40px 40px;">
            <p style="margin:0 0 6px;font-size:12px;line-height:18px;color:#64748b;">{{ __('¿El botón no funciona? Copia este enlace en tu navegador:') }}</p>
            <a href="{{ $url }}" style="font-size:12px;line-height:18px;color:#059669;word-break:break-all;">{{ $url }}</a>
        </td>
    </tr>
@endsection

@section('after'){{ __('Recibiste este correo porque alguien pidió restablecer la contraseña de esta cuenta.') }}@endsection
