@php
    $resolvedTemplate = \App\Private\Enums\Treasury\PropertyTax\PersuasiveInvoiceTemplate::resolveForTenant();
@endphp
<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        @include('pdf.treasury.partials.styles')
        @include('pdf.treasury.property-tax.partials.persuasive-invoice-styles')
        @includeWhen($resolvedTemplate->stylesPartial() !== null, $resolvedTemplate->stylesPartial() ?? '')
    </head>
    <body>
        @includeWhen($resolvedTemplate->pageChromePartial() !== null, $resolvedTemplate->pageChromePartial() ?? '', [
            'template' => $resolvedTemplate,
            'documentSettings' => $documentSettings,
        ])
        @foreach ($invoices as $entry)
            <div style="page-break-after: {{ $loop->last ? 'auto' : 'always' }};">
                @include($resolvedTemplate->contentPartial(), [
                    'invoice' => $entry['invoice'],
                    'property' => $entry['property'],
                    'documentSettings' => $documentSettings,
                    'template' => $resolvedTemplate,
                    'in_bundle' => true,
                ])
            </div>
        @endforeach
    </body>
</html>
