<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta http-equiv="Content-Type" content="text/html; charset=utf-8">

        @routes
        <script>
            window.AppConfig = @json(\App\Shared\Services\AppConfig::forClient());
        </script>
        @vite(['resources/css/private.scss', 'resources/js/private.ts'])
        <x-inertia::head />
    </head>

    <body>
        <x-inertia::app id="private-app" />
    </body>
</html>
