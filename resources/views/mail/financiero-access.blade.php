@extends('mail.layout')

@section('preheader'){{ $intro }}@endsection

@section('badge'){{ __('Cuenta IDEAL.10') }}@endsection

@section('content')
    @include('mail.partials.intro', ['name' => $account->name, 'intro' => $intro])

    @if ($reason !== null)
        <tr>
            <td class="px" style="padding:24px 40px 0;">
                @include('mail.partials.notice', ['strong' => __('Motivo:'), 'text' => $reason])
            </td>
        </tr>
        <tr>
            <td class="px" style="padding:20px 40px 0;font-size:15px;line-height:26px;color:#475569;">
                {{ __('Puede verificar la entidad con su usuario y contraseña de Financiero, o pedir la aprobación de nuevo.') }}
            </td>
        </tr>
    @endif

    @include('mail.partials.button', ['href' => $url, 'label' => __('Ir a sus entidades')])

    <tr><td style="padding:0 0 32px;"></td></tr>
@endsection

@section('after'){{ __('Recibió este correo porque pidió acceso al Financiero de esta entidad con su cuenta IDEAL.10.') }}@endsection
