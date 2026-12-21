<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta http-equiv="Content-Type" content="text/html; charset=utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        {{-- main's AMS welcome page, kept while the Site is dark (App\Http\Controllers\WelcomeController). --}}
        @vite(['resources/css/welcome.scss', 'resources/js/welcome.ts'])
        <x-inertia::head />
    </head>

    <body>
        <x-inertia::app id="welcome-app" />
    </body>
</html>
