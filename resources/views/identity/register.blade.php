@extends('identity.layout')

@section('title', __('Cree su cuenta'))

@section('content')
    <h2 class="text-2xl font-extrabold">{{ __('Cree su cuenta IDEAL.10') }}</h2>
    <p class="mt-1.5 text-sm leading-relaxed text-slate-500">{{ __('Escriba su correo. Le enviaremos un enlace para confirmar que es suyo y crear su contraseña.') }}</p>

    <form method="POST" action="{{ route('identity.register.store') }}" class="mt-6 flex flex-col gap-5">
        @csrf

        <div>
            <label for="email" class="field-label">{{ __('Correo electrónico') }}</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" autocomplete="email" required autofocus class="field-input">
            @include('identity.partials.error', ['field' => 'email'])
        </div>

        <button type="submit" class="btn-primary w-full">{{ __('Continuar') }}</button>
        <a href="{{ route('identity.login') }}" class="text-center text-sm font-semibold text-emerald-700 hover:text-emerald-600">{{ __('Ya tengo cuenta') }}</a>
    </form>
@endsection
