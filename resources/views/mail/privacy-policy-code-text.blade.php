{{ __('¡Hola, :name!', ['name' => $user->name]) }}

{{ $withdraw
    ? __('Pediste retirar la versión :number de la política de tratamiento de datos. Al retirarla, el formulario de contacto quedará cerrado hasta que se publique una nueva. Escribe este código en el panel para confirmarlo:', ['number' => $number])
    : __('Pediste publicar la versión :number de la política de tratamiento de datos. Escribe este código en el panel para confirmarlo:', ['number' => $number]) }}

{{ $code }}

{{ $withdraw ? __('Vence en :minutes minutos.', ['minutes' => $minutes]) : __('Vence en :minutes minutos y solo sirve para el texto que tenías al pedirlo.', ['minutes' => $minutes]) }}

{{ __('¿No fuiste tú?') }} {{ $withdraw
    ? __('No compartas este código. Si no pediste retirar la política, alguien podría estar usando tu cuenta: cambia tu contraseña y avisa a un administrador.')
    : __('No compartas este código. Si no pediste publicar la política, alguien podría estar usando tu cuenta: cambia tu contraseña y avisa a un administrador.') }}
