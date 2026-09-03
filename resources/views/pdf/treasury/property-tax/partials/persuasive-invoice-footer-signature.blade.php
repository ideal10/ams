{{--
    Persuasive invoice footer — "boxed" variant: signature block only.

    Parameters:
    - array{art_predial: string|null, art_notificacion: string|null, treasurer_name: string|null} $financiero
    - string|null $signature_data_uri
--}}
<table class="sig-table">
    <tr>
        <td class="sig-block text-center">
            @if($signature_data_uri)
                <img src="{{ $signature_data_uri }}" height="60" width="140" alt="">
            @endif
            <div class="fw-bold fs-2">
                {{ mb_strtoupper($financiero['treasurer_name'] ?? '') }}
                <br>
                SECRETARÍA DE HACIENDA MUNICIPAL
            </div>
        </td>
    </tr>
</table>
