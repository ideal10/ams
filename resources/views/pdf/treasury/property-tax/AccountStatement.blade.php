@php
    use App\Private\Helpers\Treasury\AssessmentLiquidationTable;
    use App\Private\Support\Money\MoneyFactory;

    // v0.1 pagination: 10 vigencia rows per page (limite 9, zero-based).
    $rowsPerPage = 10;

    $assessments = $account_statement->assessments->sortByDesc('fiscal_year')->values();
    $flags = AssessmentLiquidationTable::flags($assessments);
    $totals = AssessmentLiquidationTable::totals($assessments);
    // v0.1 always printed at least one page, even without debt.
    $chunks = $assessments->isEmpty() ? collect([$assessments]) : $assessments->chunk($rowsPerPage);

    $latestRecord = $property->latest_record;
    $latestOwnerYear = $property->owners()->max('fiscal_year');
    $owners = $property->owners()->where('fiscal_year', $latestOwnerYear)->orderBy('order')->get();
@endphp

<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        @include('pdf.treasury.partials.styles')
        <style type="text/css">
            /* estado_cuenta-specific v0.1 values */
            .fs-0 {
                font-size: 7.2pt;
            }
            .fs-1 {
                font-size: 8pt;
            }
            .fs-2 {
                font-size: 12pt;
            }
            .fs-3 {
                font-size: 14pt;
            }
            footer {
                height: 160px;
            }
        </style>
    </head>
    <body>
        @include('pdf.treasury.partials.tenant-footer', [
            'document_created_at' => $account_statement->created_at,
            'document_ip' => $account_statement->ip,
            'prepend_view' => 'pdf.treasury.property-tax.partials.account-statement-note',
            'created_label' => 'Fecha y hora elaboración',
            'printed_label' => 'Fecha y hora impresión',
        ])
        <main>
            @foreach($chunks as $chunk)
                <div>
                    @include('pdf.treasury.partials.tenant-header', [
                        'number_label' => 'No. Estado de cuenta',
                        'number_value' => $account_statement->consecutive,
                        'heading_class' => 'fs-3',
                    ])
                    <table class="border-none">
                        <tr>
                            <td colspan="10" class="border-none bg-primary fw-bold text-center fs-3">Estado de cuenta predial unificado</td>
                        </tr>
                        <tr><td class="border-none" colspan="10"></td></tr>
                    </table>
                    <table>
                        <tr class="bg-primary">
                            <td colspan="7" class="fw-bold">A. INFORMACIÓN DEL PREDIO</td>
                        </tr>
                        <tr>
                            <td>
                                <p class="fs-1 vertical-top fw-bold">Referencia Catastral</p>
                                <p>{{ $property->cadastral_code }}</p>
                            </td>
                            @if($property->registration_number)
                                <td>
                                    <p class="fs-1 vertical-top fw-bold">Matrícula Inmobiliaria</p>
                                    <p>{{ $property->registration_number }}</p>
                                </td>
                            @endif
                            <td>
                                <p class="fs-1 vertical-top fw-bold">Total</p>
                                <p>{{ sprintf('%03d', (int) $property->latest_main_owner?->total) }}</p>
                            </td>
                            <td>
                                <p class="fs-1 vertical-top fw-bold">Orden</p>
                                <p>{{ sprintf('%03d', (int) $property->latest_main_owner?->order) }}</p>
                            </td>
                            <td colspan="2">
                                <p class="fs-1 vertical-top fw-bold">Dirección del predio</p>
                                <p>{{ $latestRecord?->address }}</p>
                            </td>
                            <td>
                                <p class="fs-1 vertical-top fw-bold">Avaluo vigente</p>
                                <p>${{ number_format(MoneyFactory::toWholeUnitDecimalString($latestRecord?->appraisal_value ?? MoneyFactory::zero()), 0, ',', '.') }}</p>
                            </td>
                        </tr>
                        <tr class="bg-primary">
                            <td colspan="7" class="fw-bold">B. IDENTIFICACIÓN DEL SUJETO PASIVO DEL IMPUESTO PREDIAL UNIFICADO</td>
                        </tr>
                        <tr>
                            <td colspan="4">
                                <p class="fs-1 vertical-top fw-bold">Nombres y apellidos</p>
                                @forelse($owners as $owner)
                                    <p>{{ $owner->name }}</p>
                                @empty
                                    <p></p>
                                @endforelse
                            </td>
                            <td colspan="3">
                                <p class="fs-1 vertical-top fw-bold">Identificación</p>
                                @foreach($owners as $owner)
                                    <p>{{ $owner->identification_number }}</p>
                                @endforeach
                            </td>
                        </tr>
                        <tr class="bg-primary">
                            <td colspan="4" class="fw-bold">C. INFORMACIÓN SOBRE ÁREA DEL PREDIO</td>
                            <td colspan="3" class="fw-bold">D. CLASIFICACIÓN DEL PREDIO</td>
                        </tr>
                        <tr>
                            <td colspan="2">
                                <p class="fs-1 vertical-top fw-bold">Área del terreno </p>
                                <p>{{ $latestRecord?->hectares }} Ha - {{ $latestRecord?->square_meters }} m2</p>
                            </td>
                            <td>
                                <p class="fs-1 vertical-top fw-bold">Área construida</p>
                                <p>{{ $latestRecord?->built_area }} m2</p>
                            </td>
                            <td>
                                <p class="fs-1 vertical-top fw-bold">Tipo de predio</p>
                                <p>{{ $latestRecord?->property_type?->name }}</p>
                            </td>
                            <td colspan="2">
                                <p class="fs-1 vertical-top fw-bold">Destino socioeconómico</p>
                                <p>{{ $latestRecord?->economic_destination?->name ?? $latestRecord?->economic_destination_code }}</p>
                            </td>
                        </tr>
                    </table>
                </div>

                <div>
                    <table class="border-none">
                        <tr>
                            <td colspan="10" class="border-none bg-primary fw-bold text-center fs-3">Estado financiero</td>
                        </tr>
                        <tr><td class="border-none" colspan="10"></td></tr>
                    </table>

                    @include('pdf.treasury.partials.liquidation-table', [
                        'assessments' => $chunk,
                        'flags' => $flags,
                        'totals' => null,
                    ])

                    @if($assessments->isEmpty())
                        <p class="text-center fw-bold fs-3">Sin deuda pendiente</p>
                    @endif

                    @unless($loop->last)
                        <div style="page-break-after: always;"></div>
                    @endunless
                </div>
            @endforeach

            <table class="body-table">
                <tr class="bg-primary p-1">
                    <th class="fs-0 fw-bold">Total recuado predial</th>
                    @if($flags['bomberil'])
                        <th class="fs-0 fw-bold">Total bomberil</th>
                    @endif
                    @if($flags['ambiental'])
                        <th class="fs-0 fw-bold">Total ambiental</th>
                    @endif
                    @if($flags['alumbrado'])
                        <th class="fs-0 fw-bold">Total alumbrado</th>
                    @endif
                    <th class="fs-0 fw-bold">Total int. predial</th>
                    <th class="fs-0 fw-bold">Total descuento int. predial</th>
                    <th class="fs-0 fw-bold">Total int. sobretasas (Bom. + Amb.)</th>
                    <th class="fs-0 fw-bold">Total liquidacion</th>
                </tr>
                <tbody>
                    <tr>
                        <td class="fs-0" style="white-space: nowrap;">${{ number_format(MoneyFactory::toWholeUnitDecimalString($totals['predial']), 0, ',', '.') }}</td>
                        @if($flags['bomberil'])
                            <td class="fs-0" style="white-space: nowrap;">${{ number_format(MoneyFactory::toWholeUnitDecimalString($totals['bomberil']), 0, ',', '.') }}</td>
                        @endif
                        @if($flags['ambiental'])
                            <td class="fs-0" style="white-space: nowrap;">${{ number_format(MoneyFactory::toWholeUnitDecimalString($totals['ambiental']), 0, ',', '.') }}</td>
                        @endif
                        @if($flags['alumbrado'])
                            <td class="fs-0" style="white-space: nowrap;">${{ number_format(MoneyFactory::toWholeUnitDecimalString($totals['alumbrado']), 0, ',', '.') }}</td>
                        @endif
                        <td class="fs-0" style="white-space: nowrap;">${{ number_format(MoneyFactory::toWholeUnitDecimalString($totals['predial_intereses']), 0, ',', '.') }}</td>
                        <td class="fs-0" style="white-space: nowrap;">${{ number_format(MoneyFactory::toWholeUnitDecimalString($totals['predial_descuento_intereses']), 0, ',', '.') }}</td>
                        <td class="fs-0" style="white-space: nowrap;">${{ number_format(MoneyFactory::toWholeUnitDecimalString($totals['sobretasas_intereses']), 0, ',', '.') }}</td>
                        <td class="fs-0" style="white-space: nowrap;">${{ number_format(MoneyFactory::toWholeUnitDecimalString($totals['total']), 0, ',', '.') }}</td>
                    </tr>
                </tbody>
            </table>
        </main>
    </body>
</html>
