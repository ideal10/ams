@extends('identity.layout')

@section('title', __('Ingresar'))

@section('content')
    <h2 class="text-2xl font-extrabold">{{ __('Ingresar') }}</h2>
    @if ($continuingTo)
        <p class="mt-1.5 text-sm text-slate-500">{{ __('Continúa a') }} <strong class="text-slate-900">{{ $continuingTo }}</strong></p>
    @endif

    @if ($status)
        <p class="mt-5 rounded-xl bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">{{ $status }}</p>
    @endif

    <form method="POST" action="{{ route('identity.login.store') }}" class="mt-6 flex flex-col gap-5">
        @csrf

        <div>
            <label for="email" class="field-label">{{ __('Correo electrónico') }}</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus class="field-input">
            @include('identity.partials.error', ['field' => 'email'])
        </div>

        <div>
            <div class="mb-2 flex items-baseline justify-between gap-3">
                <label for="password" class="text-sm font-semibold text-slate-900">{{ __('Contraseña') }}</label>
                <a href="{{ route('identity.password.request') }}" class="text-sm font-semibold text-emerald-700 hover:text-emerald-600">{{ __('¿Olvidó su contraseña?') }}</a>
            </div>
            <input id="password" type="password" name="password" autocomplete="current-password" required class="field-input">
            @include('identity.partials.error', ['field' => 'password'])
        </div>

        <button type="submit" class="btn-primary w-full">{{ __('Ingresar') }}</button>

        <p class="text-center text-sm text-slate-500">{{ __('¿Primera vez? Use «¿Olvidó su contraseña?» para crear la suya.') }}</p>
    </form>
@endsection
