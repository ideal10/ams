{{--
    Fixed document footer: the issuer's contact details joined by "·", the
    document's elaboration / print timestamps and IP when given. The right-hand
    cell is left blank for the "Página X de Y" that App\Services\Pdf\DomPdfDriver
    prints there.

    Parameters:
    - \Carbon\CarbonInterface|null $document_created_at  "Elaboración" timestamp.
    - string|null $document_ip                            "Dirección IP" line.
    - bool|null $show_printed_at                          Print the "Impresión" timestamp (default true).
    - string|null $created_label / $printed_label         Timestamp labels.
--}}
@php
    use App\Services\Pdf\DocumentDate;

    $issuer = \App\Services\Pdf\DocumentIssuer::current();
    $meta = array_filter([
        isset($document_created_at) ? ($created_label ?? 'Elaboración').': '.DocumentDate::format($document_created_at, 'Y-m-d H:i:s') : null,
        ($show_printed_at ?? true) ? ($printed_label ?? 'Impresión').': '.DocumentDate::format(now(), 'Y-m-d H:i:s') : null,
        ! empty($document_ip) ? 'Dirección IP: '.$document_ip : null,
    ]);
@endphp
<div class="doc-footer">
    <table>
        <tr>
            <td>{{ implode('   ·   ', $issuer->contactLines()) }}</td>
            <td class="doc-page"></td>
        </tr>
        @if($meta)
            <tr>
                <td colspan="2" class="doc-small">{{ implode('   ·   ', $meta) }}</td>
            </tr>
        @endif
    </table>
</div>
