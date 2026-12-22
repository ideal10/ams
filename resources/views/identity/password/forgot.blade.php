@extends('identity.layout')

@section('title', __('Recuperar el acceso'))

@section('content')
    <h2 class="text-2xl font-extrabold">{{ __('Recuperar el acceso') }}</h2>
    <p class="mt-1.5 text-sm leading-relaxed text-slate-500">{{ __('Escriba el correo de su cuenta. Le enviaremos un enlace para crear una contraseña nueva.') }}</p>

    <form method="POST" action="{{ route('identity.password.email') }}" class="mt-6 flex flex-col gap-5">
        @csrf

        <div>
            <label for="email" class="field-label">{{ __('Correo electrónico') }}</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus class="field-input">
            @include('identity.partials.error', ['field' => 'email'])
        </div>

        <button type="submit" class="btn-primary w-full">{{ __('Continuar') }}</button>
        <a href="{{ route('identity.login') }}" class="text-center text-sm font-semibold text-emerald-700 hover:text-emerald-600">{{ __('Volver a ingresar') }}</a>
    </form>
@endsection
