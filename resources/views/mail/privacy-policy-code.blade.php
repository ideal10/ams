@extends('mail.layout')

@php($mono = "'SFMono-Regular',Menlo,Consolas,'Liberation Mono',monospace")

@section('preheader'){{ __('Ábrelo para ver el código. Vence en :minutes minutos.', ['minutes' => $minutes]) }}@endsection

@section('badge'){{ $withdraw ? __('Confirmar retiro') : __('Confirmar publicación') }}@endsection

@section('content')
    @include('mail.partials.intro', ['name' => $user->name, 'intro' => $withdraw
        ? __('Pediste retirar la versión :number de la política de tratamiento de datos. Al retirarla, el formulario de contacto quedará cerrado hasta que se publique una nueva. Escribe este código en el panel para confirmarlo:', ['number' => $number])
        : __('Pediste publicar la versión :number de la política de tratamiento de datos. Escribe este código en el panel para confirmarlo:', ['number' => $number])])

    <tr>
        <td class="px" align="center" style="padding:28px 40px 0;">
            <span class="code" style="display:inline-block;white-space:nowrap;background:#ecfdf5;border:1px dashed #6ee7b7;border-radius:14px;padding:14px 26px;font-family:{{ $mono }};font-size:32px;font-weight:700;letter-spacing:8px;color:#064e3b;">{{ $code }}</span>
            <p style="margin:12px 0 0;font-size:13px;color:#64748b;">{{ $withdraw ? __('Vence en :minutes minutos.', ['minutes' => $minutes]) : __('Vence en :minutes minutos y solo sirve para el texto que tenías al pedirlo.', ['minutes' => $minutes]) }}</p>
        </td>
    </tr>

    <tr>
        <td class="px" style="padding:24px 40px 40px;">
            @include('mail.partials.notice', ['strong' => __('¿No fuiste tú?'), 'text' => $withdraw
                ? __('No compartas este código. Si no pediste retirar la política, alguien podría estar usando tu cuenta: cambia tu contraseña y avisa a un administrador.')
                : __('No compartas este código. Si no pediste publicar la política, alguien podría estar usando tu cuenta: cambia tu contraseña y avisa a un administrador.')])
        </td>
    </tr>
@endsection

@section('after'){{ $withdraw ? __('Te llega porque pediste retirar la política de datos en el panel de IDEAL.10.') : __('Te llega porque pediste publicar la política de datos en el panel de IDEAL.10.') }}@endsection
