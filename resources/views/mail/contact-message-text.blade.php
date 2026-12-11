{{ __('¡Hola, :name!', ['name' => $user->name]) }}

{{ __('Llegó un mensaje desde el formulario de contacto de la página. Puedes responderle directamente a este correo.') }}

@foreach ($fields as $label => $value)
{{ $label }}: {{ $value }}
@endforeach
@if (filled($contactMessage->message))

{{ __('Mensaje') }}:
{{ $contactMessage->message }}
@endif

{{ __('Ver en el panel: :url', ['url' => $panelUrl]) }}

{{ __('Te llega porque tu rol tiene activado «Recibir correo» en los mensajes de contacto del panel de IDEAL.10.') }}
