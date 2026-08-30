<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        @include('pdf.treasury.partials.styles')
        @include('pdf.treasury.property-tax.partials.persuasive-invoice-styles')
    </head>
    <body>
        @foreach ($invoices as $entry)
            <div style="page-break-after: {{ $loop->last ? 'auto' : 'always' }};">
                @include('pdf.treasury.property-tax.partials.persuasive-invoice-content', [
                    'invoice' => $entry['invoice'],
                    'property' => $entry['property'],
                    'financiero' => $financiero,
                    'in_bundle' => true,
                ])
            </div>
        @endforeach
    </body>
</html>
