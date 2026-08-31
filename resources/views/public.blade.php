<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta http-equiv="Content-Type" content="text/html; charset=utf-8">

        @routes
        <script>
            window.BroadcastConfig = @json(\App\Shared\Services\BroadcastConfig::forClient());
        </script>
        @vite(['resources/css/public.scss', 'resources/js/public.ts'])
        <x-inertia::head />
    </head>

    <body>
        <x-inertia::app id="public-app" />
    </body>
</html>
