{{--
    Fixed page header + footer of the "IPU billing system" persuasive invoice
    variant. dompdf only repeats a fixed element on every page when it is a
    direct child of <body>, so this must be included at body level (never
    inside a per-invoice wrapper) and exactly once per document.

    Parameters:
    - \App\Private\Enums\Treasury\PropertyTax\PersuasiveInvoiceTemplate $template
    - array{art_predial: string|null, art_notificacion: string|null, treasurer_name: string|null}|null $financiero
--}}
@php
    $imageDataUri = static function (string $file): ?string {
        $path = resource_path('images/pdf/persuasive-invoice-ipu-billing-system/'.$file);

        return is_file($path) ? 'data:image/jpeg;base64,'.base64_encode(file_get_contents($path)) : null;
    };
@endphp
@include($template->headerPartial(), [
    'header_left_data_uri' => $imageDataUri('header-left.jpg'),
    'header_right_data_uri' => $imageDataUri('header-right.jpg'),
])
@include($template->footerPartial(), [
    'financiero' => $financiero ?? ['art_predial' => null, 'art_notificacion' => null, 'treasurer_name' => null],
])
