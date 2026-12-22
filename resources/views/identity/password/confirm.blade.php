@extends('identity.layout')

@section('title', __('Confirme que es usted'))

@section('content')
    <h2 class="text-2xl font-extrabold">{{ __('Confirme que es usted') }}</h2>
    <p class="mt-1.5 text-sm leading-relaxed text-slate-500">
        {{ __('Esta cuenta ya tiene contraseña. Escríbala para que le enviemos el enlace de cambio a') }}
        <strong class="text-slate-900">{{ $email }}</strong>.
    </p>

    <form method="POST" action="{{ route('identity.password.confirm.store') }}" class="mt-6 flex flex-col gap-5">
        @csrf

        <div>
            <label for="password" class="field-label">{{ __('Contraseña actual') }}</label>
            <input id="password" type="password" name="password" autocomplete="current-password" required autofocus class="field-input">
            @include('identity.partials.error', ['field' => 'password'])
        </div>

        <button type="submit" class="btn-primary w-full">{{ __('Enviar el enlace') }}</button>
        <p class="text-sm leading-relaxed text-slate-500">{{ __('¿No la recuerda? Pida a quien administra su entidad que restablezca su cuenta.') }}</p>
    </form>
@endsection
