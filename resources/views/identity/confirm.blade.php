@extends('identity.layout')

@section('title', __('Confirme sus datos'))

@section('content')
    @include('identity.partials.account')

    <h2 class="text-2xl font-extrabold">{{ __('Confirme sus datos') }}</h2>
    <p class="mt-1.5 text-sm leading-relaxed text-slate-500">{{ __('Para ver sus entidades de Financiero confirme sus datos. Le enviaremos un enlace a su correo.') }}</p>

    <form method="POST" action="{{ route('identity.password.email') }}" class="mt-6">
        @csrf
        <input type="hidden" name="email" value="{{ $account->email }}">
        <button type="submit" class="btn-primary w-full">{{ __('Enviarme el enlace') }}</button>
        @include('identity.partials.error', ['field' => 'email'])
    </form>

    <p class="mt-5 text-sm leading-relaxed text-slate-500">{{ __('Para AMS no necesita hacerlo: ábralo y ya no tendrá que escribir su contraseña.') }}</p>
@endsection
