<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        @include('pdf.treasury.partials.styles')
    </head>
    <body>
        @include('pdf.treasury.property-tax.partials.settlement-document-content', [
            'document' => $exemption,
            'years' => $exemption->years,
            'title' => $exemption->kind->label().' de impuesto predial',
            'number_label' => 'No. '.$exemption->kind->label(),
            'amount_label' => $exemption->kind === \App\Private\Enums\Treasury\PropertyTax\ExemptionKind::EXEMPTION ? 'Total exento' : 'Total exonerado',
            'property' => $property,
            'latest_record' => $latest_record,
            'main_owner' => $main_owner,
        ])
    </body>
</html>
