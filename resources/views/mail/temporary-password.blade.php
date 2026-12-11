@extends('mail.layout')

@php($mono = "'SFMono-Regular',Menlo,Consolas,'Liberation Mono',monospace")

@section('preheader'){{ __('Usuario: :username', ['username' => $user->username]) }} · {{ __('Al entrar por primera vez te pedirá elegir tu propia contraseña.') }}@endsection

@section('badge'){{ $reset ? __('Nueva clave temporal') : __('Acceso al panel') }}@endsection

@section('content')
    @include('mail.partials.intro', ['name' => $user->name, 'intro' => $intro])

    {{-- Credentials, like the contact block's white list. --}}
    <tr>
        <td class="px" style="padding:24px 40px 0;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #d1fae5;border-radius:16px;background:#f8fffb;">
                <tr>
                    <td class="cred" style="padding:18px 20px;border-bottom:1px solid #d1fae5;font-size:11px;font-weight:700;letter-spacing:1.5px;text-transform:uppercase;color:#059669;">{{ __('Usuario') }}</td>
                    <td class="cred" align="right" style="padding:18px 20px;border-bottom:1px solid #d1fae5;font-family:{{ $mono }};font-size:16px;color:#0f172a;">{{ $user->username }}</td>
                </tr>
                <tr>
                    <td class="cred" style="padding:18px 20px;font-size:11px;font-weight:700;letter-spacing:1.5px;text-transform:uppercase;color:#059669;">{{ __('Clave temporal') }}</td>
                    <td class="cred" align="right" style="padding:18px 20px;">
                        <span class="code" style="display:inline-block;white-space:nowrap;background:#ecfdf5;border:1px dashed #6ee7b7;border-radius:10px;padding:8px 14px;font-family:{{ $mono }};font-size:20px;font-weight:700;letter-spacing:2px;color:#064e3b;">{{ $password }}</span>
                    </td>
                </tr>
            </table>
        </td>
    </tr>

    @include('mail.partials.button', ['href' => $loginUrl, 'label' => __('Entrar al panel')])

    <tr>
        <td class="px" style="padding:24px 40px 40px;">
            @include('mail.partials.notice', ['strong' => __('Importante:'), 'text' => __('Al entrar por primera vez te pedirá elegir tu propia contraseña.')])
        </td>
    </tr>
@endsection

@section('after'){{ __('Si no esperabas este correo, puedes ignorarlo.') }}@endsection
