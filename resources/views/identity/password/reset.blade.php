@extends('identity.layout')

@section('title', __('Nueva contraseña'))

@section('content')
    <h2 class="text-2xl font-extrabold">{{ __('Nueva contraseña') }}</h2>

    @if ($valid)
        <p class="mt-1.5 text-sm text-slate-500">{{ __('Para :email · mínimo :count caracteres.', ['email' => $email, 'count' => $minimum]) }}</p>

        <form method="POST" action="{{ route('identity.password.store') }}" class="mt-6 flex flex-col gap-5">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <input type="hidden" name="email" value="{{ $email }}">

            @if ($asksForNumber)
                <div>
                    <label for="name" class="field-label">{{ __('Nombre completo') }}</label>
                    <input id="name" type="text" name="name" value="{{ old('name', $name) }}" autocomplete="name" maxlength="255" required autofocus class="field-input">
                    @include('identity.partials.error', ['field' => 'name'])
                </div>

                <div>
                    <label for="document_number" class="field-label">{{ __('Número de identificación, sin dígito de verificación') }}</label>
                    <input id="document_number" type="text" name="document_number" value="{{ old('document_number') }}" autocomplete="off" maxlength="20" required class="field-input">
                    <p class="mt-2 text-sm text-slate-500">{{ __('Revíselo bien: después solo soporte puede cambiarlo.') }}</p>
                    @include('identity.partials.error', ['field' => 'document_number'])
                </div>
            @endif

            <div>
                <label for="password" class="field-label">{{ __('Contraseña nueva') }}</label>
                <input id="password" type="password" name="password" autocomplete="new-password" minlength="{{ $minimum }}" required {{ $asksForNumber ? '' : 'autofocus' }} class="field-input">
                @include('identity.partials.error', ['field' => 'password'])
            </div>

            <div>
                <label for="password_confirmation" class="field-label">{{ __('Repita la contraseña') }}</label>
                <input id="password_confirmation" type="password" name="password_confirmation" autocomplete="new-password" minlength="{{ $minimum }}" required class="field-input">
            </div>

            <button type="submit" class="btn-primary w-full">{{ __('Guardar e ingresar') }}</button>
        </form>
    @else
        <p class="mt-1.5 text-sm leading-relaxed text-slate-500">{{ __('El enlace ya no es válido: venció o ya se usó.') }}</p>
        <a href="{{ route('identity.password.request') }}" class="btn-primary mt-6 w-full">{{ __('Pedir un enlace nuevo') }}</a>
    @endif
@endsection
