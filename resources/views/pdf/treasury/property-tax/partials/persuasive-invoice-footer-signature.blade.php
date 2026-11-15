{{--
    Persuasive invoice footer — "boxed" variant: signature block only.

    Parameters:
    - \App\Private\Models\Treasury\PropertyTax\DocumentSetting $documentSettings
    - string|null $signature_data_uri
--}}
<table class="sig-table">
    <tr>
        <td class="sig-block text-center">
            @if($signature_data_uri)
                <img src="{{ $signature_data_uri }}" height="60" width="140" alt="">
            @endif
            <div class="fw-bold fs-2">
                {{ mb_strtoupper($documentSettings->treasurer_name ?? '') }}
                <br>
                SECRETARÍA DE HACIENDA MUNICIPAL
            </div>
        </td>
    </tr>
</table>
