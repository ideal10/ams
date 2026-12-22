@php
    // Who to call if signing in fails, as in the Site's footer.
    $supportPhones = \App\Site\Models\SupportPhone::active()->ordered()->get()->map->publicData();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') · IDEAL.10</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite('resources/css/identity.css')
</head>
<body class="min-h-screen bg-white text-slate-900 antialiased">
<div class="flex min-h-screen flex-col lg:flex-row">
    {{-- Brand panel: what this account is for. --}}
    <section class="flex flex-col justify-between gap-10 bg-emerald-50 px-6 py-10 sm:px-12 lg:w-1/2 lg:px-14 lg:py-14">
        <a href="{{ \App\Services\Identity\IssuerSettings::url() }}" class="inline-flex">
            <img src="{{ asset('assets/img/logo/ideal10-horizontal.svg') }}" alt="IDEAL.10" class="h-10 w-auto">
        </a>

        <div class="max-w-md">
            <p class="kicker">{{ __('Cuenta IDEAL.10') }}</p>
            <h1 class="mt-3 text-3xl font-extrabold leading-tight tracking-tight sm:text-4xl">{{ __('Una sola cuenta para AMS y Financiero') }}</h1>
            <p class="mt-4 text-lg leading-relaxed text-slate-600">{{ __('Ingrese una vez y trabaje en todas las aplicaciones de su entidad.') }}</p>

            <ul class="mt-7 hidden flex-col gap-3 sm:flex">
                <li class="flex items-center gap-3">
                    <span class="icon-tile h-10 w-10">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h10"/></svg>
                    </span>
                    <span class="text-[15px] text-slate-700">{{ __('AMS · oficina de la entidad') }}</span>
                </li>
                <li class="flex items-center gap-3">
                    <span class="icon-tile h-10 w-10">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 19V9m6 10V5m6 14v-7m4 7H2"/></svg>
                    </span>
                    <span class="text-[15px] text-slate-700">{{ __('Financiero · contabilidad, presupuesto y tesorería') }}</span>
                </li>
            </ul>
        </div>

        <p class="text-sm text-slate-500">
            ideal-10.com
            @foreach ($supportPhones as $phone)
                · {{ __('Soporte') }}: <a href="{{ $phone['href'] }}" class="font-semibold text-emerald-700 hover:text-emerald-600">{{ $phone['number'] }}</a>
            @endforeach
        </p>
    </section>

    {{-- The step itself. --}}
    <section class="flex flex-1 items-center justify-center px-4 py-10 sm:px-12 lg:py-14">
        <main class="card w-full max-w-md rounded-3xl p-8 shadow-xl shadow-slate-900/5 sm:p-9">
            @yield('content')
        </main>
    </section>
</div>
</body>
</html>
