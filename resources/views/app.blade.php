<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>

        @routes
        @vite(['resources/css/app.scss', 'resources/js/app.js'])
        @inertiaHead
    </head>

    <body>
        @inertia
    </body>
</html>
