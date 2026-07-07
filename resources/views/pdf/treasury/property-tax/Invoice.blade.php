<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        @include('pdf.treasury.partials.styles')
    </head>
    <body>
        @include('pdf.treasury.property-tax.partials.invoice-content', [
            'invoice' => $invoice,
            'property' => $property,
        ])
    </body>
</html>
