{{ filled($user->name) ? __('¡Hola, :name!', ['name' => $user->name]) : __('¡Hola!') }}

{{ __('Recibimos una solicitud para crear o cambiar la contraseña de su cuenta IDEAL.10 (:email), la que usa para ingresar a AMS y Financiero. Ábrala en este enlace:', ['email' => $user->email]) }}

{{ $url }}

{{ __('El enlace vence en :count minutos.', ['count' => $expiresInMinutes]) }}

{{ __('¿No lo pidió?') }} {{ __('Ignore este correo: su contraseña no cambia y nadie puede cambiarla sin este enlace.') }}
