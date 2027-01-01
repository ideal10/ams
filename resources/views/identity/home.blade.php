@extends('identity.layout')

@section('title', __('Sus entidades'))

@section('content')
    @include('identity.partials.account')
    @include('identity.partials.status')

    @if ($cameFrom)
        <p class="mb-5 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900">
            {{ __('Venía de') }} <strong>{{ $cameFrom['label'] }}</strong>.
            <a href="{{ $cameFrom['url'] }}" class="font-semibold underline">{{ __('Continuar') }}</a>
        </p>
    @endif

    <h2 class="text-2xl font-extrabold">{{ __('Sus entidades') }}</h2>

    @if ($rows->isEmpty())
        <p class="mt-1.5 text-sm leading-relaxed text-slate-500">{{ __('No encontramos entidades con su número de identificación.') }} {{ $open->isEmpty() ? __('Todavía no hay entidades para elegir: use su usuario y contraseña de siempre en Financiero.') : __('Elija su entidad en la lista.') }}</p>
    @else
        <p class="mt-1.5 text-sm leading-relaxed text-slate-500">
            {{ $account->is_support ? __('La cuenta de soporte entra a todas.') : __('Verifique cada una, una sola vez, con su usuario y contraseña de Financiero.') }}
        </p>

        <ul class="mt-5 divide-y divide-slate-100 rounded-2xl border border-slate-200">
            @foreach ($rows as $row)
                @php
                    $linked = $row['state'] === \App\Services\Identity\AccountEntities::LINKED;
                @endphp
                <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-4">
                    <div class="min-w-0">
                        <p class="text-[15px] font-semibold text-slate-900">{{ $row['client']->entity->name }}</p>
                        <p @class(['text-sm', 'text-emerald-700' => $linked, 'text-slate-500' => ! $linked])>{{ match ($row['state']) {
                            \App\Services\Identity\AccountEntities::LINKED => __('Verificada'),
                            \App\Services\Identity\AccountEntities::REQUESTED => __('En aprobación'),
                            default => __('Pendiente'),
                        } }}</p>
                    </div>

                    @if ($linked)
                        <a href="{{ $row['client']->financieroUrl('/identity/login') }}" class="btn-compact-primary">{{ __('Abrir Financiero') }}</a>
                        @unless ($account->is_support)
                            <p class="w-full text-sm text-slate-500">
                                {{ __('¿No puede entrar?') }}
                                <a href="{{ route('identity.entities.show', $row['client']->entity) }}" class="font-semibold text-emerald-700 hover:text-emerald-600">{{ __('Verifique de nuevo') }}</a>
                            </p>
                        @endunless
                    @else
                        <a href="{{ route('identity.entities.show', $row['client']->entity) }}" class="btn-compact-primary">{{ __('Verificar') }}</a>
                    @endif
                </li>
            @endforeach
        </ul>

        <p class="mt-3 text-sm leading-relaxed text-slate-500">{{ __('Al abrir Financiero: si su entidad todavía no ha cambiado, use su usuario y contraseña de siempre.') }}</p>
    @endif

    @if ($open->isNotEmpty())
        <details class="mt-6" @if ($rows->isEmpty()) open @endif>
            <summary class="cursor-pointer text-sm font-semibold text-emerald-700 hover:text-emerald-600">{{ __('¿No ve su entidad? Elíjala aquí') }}</summary>
            <ul class="mt-3 max-h-72 divide-y divide-slate-100 overflow-y-auto rounded-2xl border border-slate-200">
                @foreach ($open as $client)
                    <li><a href="{{ route('identity.entities.show', $client->entity) }}" class="block px-4 py-3 text-sm text-slate-700 hover:bg-emerald-50">{{ $client->entity->name }}</a></li>
                @endforeach
            </ul>
        </details>
    @endif
@endsection
