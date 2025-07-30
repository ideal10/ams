<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta http-equiv="Content-Type" content="text/html; charset=utf-8">

        @routes
        @vite(['resources/css/organization.scss', 'resources/js/organization/app.ts'])
        @inertiaHead
    </head>

    <body class="dark">
        @inertia('organization-app')
    </body>
</html>
