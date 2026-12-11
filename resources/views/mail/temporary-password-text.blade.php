{{ __('¡Hola, :name!', ['name' => $user->name]) }}

{{ $intro }}

{{ __('Usuario: :username', ['username' => $user->username]) }}
{{ __('Clave temporal: :password', ['password' => $password]) }}

{{ __('Entra aquí: :url', ['url' => $loginUrl]) }}

{{ __('Al entrar por primera vez te pedirá elegir tu propia contraseña.') }}
