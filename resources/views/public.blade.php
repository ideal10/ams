<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta http-equiv="Content-Type" content="text/html; charset=utf-8">

        @routes
        @vite(['resources/css/public.scss', 'resources/js/public/app.ts'])
        @inertiaHead
    </head>

    <body>
        @inertia('public-app')
    </body>
</html>
