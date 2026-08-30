<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        @include('pdf.treasury.partials.styles')
        @include('pdf.treasury.property-tax.partials.persuasive-invoice-styles')
    </head>
    <body>
        @include('pdf.treasury.property-tax.partials.persuasive-invoice-content', [
            'invoice' => $invoice,
            'property' => $property,
            'latest_record' => $latest_record ?? null,
            'main_owner' => $main_owner ?? null,
            'financiero' => $financiero ?? null,
        ])
    </body>
</html>
