{{--
    v0.1-style tenant header table: logo | name/NIT/entity | document number box.

    Parameters:
    - string $number_label   Label of the right-hand box (e.g. "No. de recibo").
    - mixed  $number_value   Value shown under the label.
    - string|null $date_label  Optional second label (e.g. "Fecha de liquidación").
    - mixed|null  $date_value  Optional second value.
    - string|null $heading_class  Font-size class for the tenant name and label
                                  (v0.1 used fs-2 on invoices, fs-3 on estados de cuenta).
    - string|null $tenant_logo_data_uri  Pre-resolved logo (see
                                  App\Office\Helpers\Treasury\TreasuryLogoHelper), preferred
                                  over the legacy tenant()->imagen field when given.
--}}
@php
    use App\Office\Helpers\Treasury\TreasuryLogoHelper;

    $tenantImagePath = $tenant_logo_data_uri ?? TreasuryLogoHelper::base64ForTenant() ?? '';

    if (! $tenantImagePath) {
        if (strstr((string) tenant()->imagen, 'tenants')) {
            $tenantImagePath = url('storage/'.tenant()->imagen);
        } elseif (tenant()->imagen) {
            $tenantImagePath = 'data:image/png;base64,'.tenant()->imagen;
        }
    }

    $headerRowspan = isset($date_label) ? 4 : 2;
    $headingClass = $heading_class ?? 'fs-2';
@endphp
<table>
    <tr>
        <td rowspan="{{ $headerRowspan }}" class="w33">
            <div style="display: block; margin-left: auto; margin-right: auto; font-size: 16px; text-align: center;">
                @if($tenantImagePath)
                    <img src="{{ $tenantImagePath }}" height="80" width="80" alt="">
                @endif
            </div>
        </td>
        <td rowspan="{{ $headerRowspan }}" class="w33 text-center">
            <p class="{{ $headingClass }}">{{ tenant()->name }}</p>
            <p>NIT: {{ $entitySettings->identification_number }}</p>
            <p>{{ $entitySettings->entity }}</p>
        </td>
        <td class="bg-primary w-33 {{ $headingClass }} fw-bold text-center">{{ $number_label }}</td>
    </tr>
    <tr>
        <td class="text-center">{{ $number_value }}</td>
    </tr>
    @isset($date_label)
        <tr>
            <td class="bg-primary w-33 fs-2 fw-bold text-center">{{ $date_label }}</td>
        </tr>
        <tr>
            <td class="text-center">{{ $date_value }}</td>
        </tr>
    @endisset
</table>
