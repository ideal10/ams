<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        @include('pdf.treasury.partials.styles')
    </head>
    <body>
        @include('pdf.treasury.property-tax.partials.clearance-certificate-content', [
            'clearanceCertificate' => $clearanceCertificate,
            'property' => $property,
            'latest_record' => $latest_record,
            'main_owner' => $main_owner,
            'owners' => $owners,
            'processed_by_name' => $processed_by_name,
            'signer_name' => $signer_name,
            'signer_title' => $signer_title,
        ])
    </body>
</html>
