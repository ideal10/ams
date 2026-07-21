<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        @include('pdf.treasury.partials.styles')
    </head>
    <body>
        @include('pdf.treasury.property-tax.partials.forgiveness-content', [
            'forgiveness' => $forgiveness,
            'property' => $property,
            'latest_record' => $latest_record,
            'main_owner' => $main_owner,
        ])
    </body>
</html>
