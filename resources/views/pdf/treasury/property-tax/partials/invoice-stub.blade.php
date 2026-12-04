{{--
    Payment stub ("Copia contribuyente" / "Copia banco"): cut line, issuer,
    invoice reference block and optional barcode.

    Parameters:
    - string $copy_label       "Copia contribuyente" or "Copia banco".
    - \App\Office\Models\Treasury\PropertyTax\Invoice $invoice
    - \App\Office\Models\Treasury\Property $property
    - string $billed_period    e.g. "2020 - 2026".
    - string|null $barcode_png Base64 PNG of the barcode, when available.
    - string|null $barcode_human
--}}
<div style="page-break-inside: avoid;">
    <div class="doc-cut" style="margin-top: 6px;"></div>
    <table class="doc-layout">
        <tr>
            <td class="doc-small doc-bold doc-muted">{{ mb_strtoupper($copy_label) }}</td>
            <td class="doc-small doc-right">{{ tenant()->name }} · {{ $entitySettings->entity }}</td>
        </tr>
    </table>
    <table class="doc-fields doc-fields-compact" style="margin-top: 2px;">
        <tr>
            <td>
                <span class="doc-label">Referencia catastral</span>
                <span class="doc-value">{{ $property->cadastral_code }}</span>
            </td>
            <td>
                <span class="doc-label">Periodo facturado</span>
                <span class="doc-value">{{ $billed_period }}</span>
            </td>
            <td>
                <span class="doc-label">No. liquidación</span>
                <span class="doc-value doc-bold">{{ $invoice->consecutive }}</span>
            </td>
        </tr>
    </table>
    @if($barcode_png)
        <div class="doc-center">
            <img src="data:image/png;base64,{{ $barcode_png }}" style="display: block; width: 140mm; height: 14mm; margin: 1.5mm auto 0.5mm auto;" alt="barcode" />
            <p class="doc-small">{{ $barcode_human }}</p>
            <p class="doc-small doc-muted">Señor Cajero: Por favor no colocar el sello en el código de barras</p>
        </div>
    @endif
</div>
