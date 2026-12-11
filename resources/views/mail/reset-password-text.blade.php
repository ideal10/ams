{{ __('¡Hola, :name!', ['name' => $user->name]) }}

{{ __('Recibimos una solicitud para restablecer la contraseña de tu cuenta :username en el panel de IDEAL.10. Elige una nueva en este enlace:', ['username' => $user->username]) }}

{{ $url }}

{{ __('El enlace vence en :count minutos.', ['count' => $expiresInMinutes]) }}

{{ __('¿No fuiste tú?') }} {{ __('Ignora este correo: tu contraseña actual sigue funcionando y nadie puede cambiarla sin este enlace.') }}
