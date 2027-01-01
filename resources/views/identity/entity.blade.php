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

    <a href="{{ route('identity.home') }}" class="mt-5 block text-center text-sm font-semibold text-emerald-700 hover:text-emerald-600">{{ __('Volver a sus entidades') }}</a>
@endsection
