{{-- v0.1 estado_cuenta footer note: collection account and daily-increase warning. --}}
<table class="border-none">
    @if(tenant()->bank_account)
        <tr>
            <td class="border-none">
                <p class="text-center fs-1">
                    Consignar a: {{ tenant()->bank_account }}
                </p>
            </td>
        </tr>
    @endif

    <tr><td colspan="10" class="border-none"></td></tr>

    <tr>
        <td class="border-none">
            <p class="fi mb-3 fw-bold text-center">
                Nota: El estado de cuenta no es válido como factura de pago, si desea pagar el valor total del presente dia,
                deberá acercarse al funcionario para generar la factura, en caso contrario, el valor total seguirá incrementando diariamente.
            </p>
            <p class="text-center fs-1">
                Señor contribuyente, La Alcaldía del municipio de {{ tenant()->name }} lo invita a pagar su impuesto predial.
                Recuerde que para realizar su pago, deben acercarse a la secretaría de hacienda municipal y reclamar la liquidación correspondiente.
                'Evitese sanciones y embargos'.
            </p>
        </td>
    </tr>
</table>
