@extends('identity.layout')

@section('title', __('Revise su correo'))

@section('content')
    <div class="flex flex-col items-center gap-4 text-center">
        <span class="icon-avatar">
            <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
        </span>
        <h2 class="text-2xl font-extrabold">{{ __('Revise su correo') }}</h2>
        <p class="text-sm leading-relaxed text-slate-600">{{ __('Si el correo pertenece a una cuenta IDEAL.10, le llegó un enlace que vence en :count minutos.', ['count' => $expiresInMinutes]) }}</p>
        <p class="text-sm leading-relaxed text-slate-500">{{ __('Use el último correo que recibió: cada enlace nuevo cancela el anterior.') }}</p>
        <a href="{{ route('identity.login') }}" class="link-arrow">{{ __('Volver a ingresar') }}</a>
    </div>
@endsection
