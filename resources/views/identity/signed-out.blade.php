@extends('identity.layout')

@section('title', __('Sesión cerrada'))

@section('content')
    <div class="flex flex-col items-center gap-4 text-center">
        <span class="icon-avatar-muted">
            <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4m7 14 5-5-5-5m5 5H9"/></svg>
        </span>
        <h2 class="text-2xl font-extrabold">{{ __('Sesión cerrada') }}</h2>
        <p class="text-sm leading-relaxed text-slate-600">{{ __('Cerró la sesión de IDEAL.10. Ya puede cerrar esta ventana.') }}</p>
        <a href="{{ route('identity.login') }}" class="link-arrow">{{ __('Volver a ingresar') }}</a>
    </div>
@endsection
