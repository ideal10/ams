@extends('identity.layout')

@section('title', __('Nueva contraseña'))

@section('content')
    <h2 class="text-2xl font-extrabold">{{ __('Nueva contraseña') }}</h2>

    @if ($valid)
        <p class="mt-1.5 text-sm text-slate-500">{{ __('Para :email · mínimo 8 caracteres.', ['email' => $email]) }}</p>

        <form method="POST" action="{{ route('identity.password.store') }}" class="mt-6 flex flex-col gap-5">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <input type="hidden" name="email" value="{{ $email }}">

            <div>
                <label for="password" class="field-label">{{ __('Contraseña nueva') }}</label>
                <input id="password" type="password" name="password" autocomplete="new-password" minlength="8" required autofocus class="field-input">
                @include('identity.partials.error', ['field' => 'password'])
            </div>

            <div>
                <label for="password_confirmation" class="field-label">{{ __('Repita la contraseña') }}</label>
                <input id="password_confirmation" type="password" name="password_confirmation" autocomplete="new-password" minlength="8" required class="field-input">
            </div>

            <button type="submit" class="btn-primary w-full">{{ __('Guardar e ingresar') }}</button>
        </form>
    @else
        <p class="mt-1.5 text-sm leading-relaxed text-slate-500">{{ __('El enlace ya no es válido: venció o ya se usó.') }}</p>
        <a href="{{ route('identity.password.request') }}" class="btn-primary mt-6 w-full">{{ __('Pedir un enlace nuevo') }}</a>
    @endif
@endsection
