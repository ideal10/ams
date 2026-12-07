{{--
    v0.1 payment stub ("Copia contribuyente" / "Copia banco"): cut line,
    tenant identification, invoice reference block and optional barcode.

    Parameters:
    - string $copy_label       "Copia contribuyente" or "Copia banco".
    - \App\Office\Models\Treasury\PropertyTax\Invoice $invoice
    - \App\Office\Models\Treasury\Property $property
    - string $billed_period    e.g. "2020 - 2026".
    - string|null $barcode_png Base64 PNG of the barcode, when available.
    - string|null $barcode_human
--}}
<tr><td class="border-none text-center fw-bold fs-0" colspan="10">{{ $copy_label }}</td></tr>
<tr><td class="border-dotted" colspan="10"></td></tr>
<tr>
    <td colspan="10" class="border-none text-center">
        <p class="fs-0">{{ tenant()->name }}</p>
        <p class="fs-0">{{ $entitySettings->entity }}</p>
    </td>
</tr>
<tr>
    <td colspan="4">
        <p class="fs-0 vertical-top fw-bold">Referencia Catastral</p>
        <p class="fs-0">{{ $property->cadastral_code }}</p>
    </td>
    <td colspan="3">
        <p class="fs-0 vertical-top fw-bold">Periodo facturado</p>
        <p class="fs-0">{{ $billed_period }}</p>
    </td>
    <td colspan="3">
        <p class="fs-0 vertical-top fw-bold">No liquidación</p>
        <p class="fs-0">{{ $invoice->consecutive }}</p>
    </td>
</tr>
@if($barcode_png)
    <tr>
        <td colspan="10" class="border-none text-center"><img src="data:image/png;base64,{{ $barcode_png }}" class="barcode" alt="barcode" /></td>
    </tr>
    <tr>
        <td colspan="10" class="border-none text-center">
            <p class="fs-s-1">{{ $barcode_human }}</p>
            <p class="fs-s-1">
                Señor Cajero: Por favor no colocar el sello en el código de barras
            </p>
        </td>
    </tr>
@endif
