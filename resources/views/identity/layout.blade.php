<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') · IDEAL.10</title>
    {{-- Self-contained on purpose: the issuer ships no frontend bundle. --}}
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; background: #f1f5f9; color: #0f172a; font: 16px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
        main { width: 100%; max-width: 24rem; margin: 1rem; padding: 2rem; background: #fff; border-radius: .75rem; box-shadow: 0 1px 3px rgba(15, 23, 42, .1); }
        h1 { margin: 0 0 .25rem; font-size: 1.25rem; }
        p { margin: 0 0 1rem; color: #475569; }
        label { display: block; margin: 1rem 0 .25rem; font-size: .875rem; font-weight: 600; }
        input { width: 100%; padding: .625rem .75rem; border: 1px solid #cbd5e1; border-radius: .5rem; font: inherit; }
        input:focus { outline: 2px solid #2563eb; outline-offset: 1px; }
        button { width: 100%; margin-top: 1.5rem; padding: .625rem; border: 0; border-radius: .5rem; background: #1d4ed8; color: #fff; font: inherit; font-weight: 600; cursor: pointer; }
        button:hover { background: #1e40af; }
        .error { margin: .25rem 0 0; color: #b91c1c; font-size: .875rem; }
        .brand { margin-bottom: 1.5rem; font-weight: 700; letter-spacing: .02em; color: #1d4ed8; }
    </style>
</head>
<body>
<main>
    <div class="brand">IDEAL.10</div>
    @yield('content')
</main>
</body>
</html>
