<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta http-equiv="Content-Type" content="text/html; charset=utf-8">

        @routes
        @vite(['resources/css/counter.scss', 'resources/js/counter.ts'])
        <x-inertia::head />
    </head>

    <body>
        <x-inertia::app id="counter-app" />
    </body>
</html>
