{{--
    v0.1-style fixed footer: tenant contact lines, generation/print timestamps,
    request IP and page counter.

    Parameters:
    - \Carbon\CarbonInterface|null $document_created_at  "Elaboración" timestamp.
    - string|null $document_ip                            "Dirección IP" line.
    - string|null $prepend_view  Optional view name rendered inside the footer
                                 before the contact table (e.g. the account
                                 statement note block).
    - string|null $created_label / $printed_label  Timestamp labels (v0.1 used
                                 "Elaboración"/"Impresión" on invoices and
                                 "Fecha y hora elaboración"/"Fecha y hora
                                 impresión" on estados de cuenta).
--}}
<footer>
    @isset($prepend_view)
        @include($prepend_view)
    @endisset
    <table class="border-none">
        <tr><td colspan="10" class="border-none"></td></tr>
        <tr>
            <td colspan="10" class="border-none">
                <p class="text-center fs-0 m-0">Dirección: {{ $entitySettings->address }} - teléfono: {{ $entitySettings->phone_number }}</p>
                <p class="text-center fs-0 m-0">Correo: {{ $entitySettings->email }} - Sitio web: {{ $entitySettings->website }}</p>
            </td>
        </tr>
        <tr>
            <td class="border-none">
                <p class="fs-s-1 text-start">{{ $created_label ?? 'Elaboración' }}: {{ $document_created_at?->copy()->setTimezone('America/Bogota')->format('Y-m-d H:i:s') }}</p>
            </td>
            <td class="border-none">
                <p class="fs-s-1 text-center">{{ $printed_label ?? 'Impresión' }}: {{ now()->setTimezone('America/Bogota')->format('Y-m-d H:i:s') }}</p>
            </td>
            <td class="border-none" colspan="6">
                <p class="fs-s-1 text-center">Dirección IP: {{ $document_ip }}</p>
            </td>
            <td class="border-none" colspan="2">
                <p class="fs-s-1 text-right page-num"></p>
            </td>
        </tr>
    </table>
</footer>
