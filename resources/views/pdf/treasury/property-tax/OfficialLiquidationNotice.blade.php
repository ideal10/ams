<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        @include('pdf.treasury.partials.styles')
        <style type="text/css">
            p {
                text-align: justify;
            }
            .page-num::before {
                content: none;
            }
        </style>
    </head>
    <body>
        @include('pdf.treasury.property-tax.partials.persuasive-notice-footer')

        @include('pdf.treasury.property-tax.partials.official-liquidation-notice-content', [
            'invoice' => $invoice,
            'property' => $property,
            'financiero' => $financiero,
        ])
    </body>
</html>
