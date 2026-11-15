@php
    $resolvedTemplate = $template ?? \App\Private\Enums\Treasury\PropertyTax\PersuasiveInvoiceTemplate::resolveForTenant();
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
        @include($resolvedTemplate->contentPartial(), [
            'invoice' => $invoice,
            'property' => $property,
            'latest_record' => $latest_record ?? null,
            'main_owner' => $main_owner ?? null,
            'documentSettings' => $documentSettings ?? null,
            'template' => $resolvedTemplate,
        ])
    </body>
</html>
