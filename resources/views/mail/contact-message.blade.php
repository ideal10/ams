@extends('mail.layout')

@section('preheader'){{ $contactMessage->fullName() }} · {{ $contactMessage->organization }}@endsection

@section('badge'){{ __('Nuevo mensaje de contacto') }}@endsection

@section('content')
    @include('mail.partials.intro', ['name' => $user->name, 'intro' => __('Llegó un mensaje desde el formulario de contacto de la página. Puedes responderle directamente a este correo.')])

    {{-- The visitor's details, like the credentials list of the temporary password mail. --}}
    <tr>
        <td class="px" style="padding:24px 40px 0;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #d1fae5;border-radius:16px;background:#f8fffb;">
                @foreach ($fields as $label => $value)
                    <tr class="stack">
                        <td class="cred" style="padding:14px 20px;{{ $loop->last ? '' : 'border-bottom:1px solid #d1fae5;' }}font-size:11px;font-weight:700;letter-spacing:1.5px;text-transform:uppercase;color:#059669;white-space:nowrap;">{{ $label }}</td>
                        <td class="cred" align="right" style="padding:14px 20px;{{ $loop->last ? '' : 'border-bottom:1px solid #d1fae5;' }}font-size:15px;color:#0f172a;word-break:break-word;">{{ $value }}</td>
                    </tr>
                @endforeach
            </table>
        </td>
    </tr>

    @if (filled($contactMessage->message))
        <tr>
            <td class="px" style="padding:20px 40px 0;">
                <p style="margin:0 0 8px;font-size:11px;font-weight:700;letter-spacing:1.5px;text-transform:uppercase;color:#059669;">{{ __('Mensaje') }}</p>
                <p style="margin:0;font-size:15px;line-height:24px;color:#334155;white-space:pre-line;word-break:break-word;">{{ $contactMessage->message }}</p>
            </td>
        </tr>
    @endif

    @include('mail.partials.button', ['href' => $panelUrl, 'label' => __('Ver en el panel')])

    <tr><td style="padding:0 0 32px;"></td></tr>
@endsection

@section('after'){{ __('Te llega porque tu rol tiene activado «Recibir correo» en los mensajes de contacto del panel de IDEAL.10.') }}@endsection
