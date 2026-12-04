<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        @include('pdf.document.styles')
        <style type="text/css">
            /* Bundles print each invoice's header in the flow, so no fixed header margin is needed. */
            @page {
                margin: 30px 30px 40px 30px;
            }
        </style>
    </head>
    <body>
        @foreach ($invoices as $entry)
            <div style="page-break-after: {{ $loop->last ? 'auto' : 'always' }};">
                @include('pdf.treasury.property-tax.partials.invoice-content', [
                    'invoice' => $entry['invoice'],
                    'property' => $entry['property'],
                    'in_bundle' => true,
                ])
            </div>
        @endforeach
    </body>
</html>
