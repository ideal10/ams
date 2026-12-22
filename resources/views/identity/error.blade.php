@extends('identity.layout')

@section('title', __('No se pudo iniciar sesión'))

@section('content')
    <div class="flex flex-col items-center gap-4 text-center">
        <span class="flex h-14 w-14 items-center justify-center rounded-full bg-red-50 text-red-700">
            <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 8v5m0 3h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/></svg>
        </span>
        <h2 class="text-2xl font-extrabold">{{ __('No se pudo iniciar sesión') }}</h2>
        <p class="text-sm leading-relaxed text-slate-600">{{ $message }}</p>
        <p class="text-sm text-slate-500">{{ __('Vuelva a la aplicación e inténtelo de nuevo. Si el problema sigue, comuníquese con soporte.') }}</p>
    </div>
@endsection
