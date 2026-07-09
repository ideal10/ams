<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        @include('pdf.treasury.partials.styles')
        <style type="text/css">
            /* Bundles stack many invoices: the fixed per-invoice footer would overlap on every page. */
            footer {
                display: none;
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
