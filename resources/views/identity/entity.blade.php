@extends('identity.layout')

@section('title', $client->entity->name)

@section('content')
    @include('identity.partials.account')
    @include('identity.partials.status')

    <h2 class="text-2xl font-extrabold">{{ $client->entity->name }}</h2>
    <p class="mt-1.5 text-sm leading-relaxed text-slate-500">
        {{ $linked
            ? __('Ya está verificada. Si no puede entrar, verifique de nuevo con su usuario y contraseña de Financiero.')
            : __('Escriba su usuario y contraseña de Financiero en esta entidad. Solo los pedimos esta vez y no los guardamos.') }}
    </p>

    <form method="POST" action="{{ route('identity.entities.verify', $client->entity) }}" class="mt-6 flex flex-col gap-5">
        @csrf

        <div>
            <label for="username" class="field-label">{{ __('Usuario de Financiero') }}</label>
            <input id="username" type="text" name="username" value="{{ old('username') }}" autocomplete="off" autocapitalize="none" spellcheck="false" maxlength="255" required autofocus class="field-input">
            @include('identity.partials.error', ['field' => 'username'])
        </div>

        <div>
            <label for="password" class="field-label">{{ __('Contraseña de Financiero') }}</label>
            <input id="password" type="password" name="password" autocomplete="off" maxlength="255" required class="field-input">
            @include('identity.partials.error', ['field' => 'password'])
        </div>

        <button type="submit" class="btn-primary w-full">{{ __('Verificar') }}</button>
    </form>

    <section class="mt-7 border-t border-slate-100 pt-6">
        <h3 class="text-sm font-bold text-slate-900">{{ __('¿Olvidó su usuario o su contraseña, o no puede verificar?') }}</h3>

        @if ($requested)
            <p class="mt-2 text-sm leading-relaxed text-slate-600">{{ __('Su solicitud está en revisión. Le escribiremos a :email.', ['email' => $account->email]) }}</p>
        @else
            <p class="mt-2 text-sm leading-relaxed text-slate-500">{{ __('Pídanos que la aprobemos. También puede pedir a quien administra Financiero en su entidad una contraseña temporal y verificar con ella, que suele ser más rápido.') }}</p>

            <form method="POST" action="{{ route('identity.entities.request', $client->entity) }}" class="mt-4 flex flex-col gap-4">
                @csrf

                <div>
                    <label for="message" class="field-label">{{ __('Cuéntenos su cargo y un teléfono (opcional)') }}</label>
                    <textarea id="message" name="message" rows="2" maxlength="300" class="field-input">{{ old('message') }}</textarea>
                    @include('identity.partials.error', ['field' => 'message'])
                </div>

                <button type="submit" class="btn-secondary w-full">{{ __('Pedir aprobación') }}</button>
            </form>
        @endif
    </section>

    <a href="{{ route('identity.home') }}" class="mt-5 block text-center text-sm font-semibold text-emerald-700 hover:text-emerald-600">{{ __('Volver a sus entidades') }}</a>
@endsection
