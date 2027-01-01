{{ filled($account->name) ? __('¡Hola, :name!', ['name' => $account->name]) : __('¡Hola!') }}

{{ $intro }}
@if ($reason !== null)

{{ __('Motivo:') }} {{ $reason }}

{{ __('Puede verificar la entidad con su usuario y contraseña de Financiero, o pedir la aprobación de nuevo.') }}
@endif

{{ __('Ir a sus entidades') }}: {{ $url }}
