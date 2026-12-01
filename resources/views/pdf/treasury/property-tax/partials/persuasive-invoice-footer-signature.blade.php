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
                <img src="{{ $signature_data_uri }}" height="60" width="180" alt="">
            @else
                <span style="display: inline-block; width: 180px; height: 60px;"></span>
            @endif
            <div class="fw-bold fs-2">
                {{ mb_strtoupper($documentSettings->treasurer_name ?? 'Nombre Tesorer@') }}
                <br>
                {{ mb_strtoupper($documentSettings->treasurer_title ?? 'Cargo Tesorer@') }}
            </div>
        </td>
    </tr>
</table>
