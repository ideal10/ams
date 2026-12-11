<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

        @vite(['resources/css/admin.css', 'resources/js/admin.ts', "resources/js/admin/pages/{$page['component']}.vue"])
        {{-- Each page names the tab (components/PageHeader.vue): "Servicios · Admin · IDEAL.10". --}}
        <x-inertia::head>
            <title data-inertia>Admin · IDEAL.10</title>
        </x-inertia::head>
    </head>
    {{-- The Admin is rendered in the browser only (no SSR). --}}
    <body class="font-sans antialiased">
        <x-inertia::app id="admin-app" />
    </body>
</html>
