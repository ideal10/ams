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

        @foreach($invoices as $entry)
            <div style="page-break-after: {{ $loop->last ? 'auto' : 'always' }};">
                @include('pdf.treasury.property-tax.partials.official-liquidation-notice-content', [
                    'invoice' => $entry['invoice'],
                    'property' => $entry['property'],
                    'financiero' => $financiero,
                ])
            </div>
        @endforeach
    </body>
</html>
