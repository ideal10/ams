@extends('identity.layout')

@section('title', __('Sesión iniciada'))

@section('content')
    <div class="flex flex-col items-center gap-4 text-center">
        <span class="icon-avatar">
            <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
        </span>
        <h2 class="text-2xl font-extrabold">{{ __('Sesión iniciada') }}</h2>
        <p class="text-sm text-slate-600">
            <strong class="text-slate-900">{{ $account->name }}</strong><br>
            {{ $account->email }}
        </p>
        <p class="text-sm text-slate-500">{{ __('Abra AMS o Financiero de su entidad: ya no tendrá que escribir su contraseña.') }}</p>

        <form method="POST" action="{{ route('identity.logout') }}" class="mt-2 w-full">
            @csrf
            <button type="submit" class="btn-secondary w-full">{{ __('Cerrar sesión') }}</button>
        </form>
    </div>
@endsection
