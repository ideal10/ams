<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        @include('pdf.treasury.partials.styles')
        <style type="text/css">
            /* Bundles stack many notices: the fixed per-notice footer would overlap on every page. */
            footer {
                display: none;
            }
        </style>
    </head>
    <body>
        @foreach ($invoices as $entry)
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
