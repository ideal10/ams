@php
    use App\Office\Helpers\Treasury\AssessmentLiquidationTable;
    use App\Office\Support\Money\MoneyFactory;
    use App\Services\Pdf\DocumentDate;

    $assessments = $account_statement->assessments->sortByDesc('fiscal_year')->values();
    $flags = AssessmentLiquidationTable::flags($assessments);
    $rows = AssessmentLiquidationTable::rows($account_statement->printedYearAmounts());
    $totals = AssessmentLiquidationTable::totals($rows);

    $latestRecord = $property->latest_record;
    $pesos = fn (int $value): string => '$'.number_format($value, 0, ',', '.');
    $money = fn ($value): string => '$'.number_format(MoneyFactory::toWholeUnitDecimalString($value ?? MoneyFactory::zero()), 0, ',', '.');
@endphp

<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        @include('pdf.document.styles')
    </head>
    <body>
        @include('pdf.document.header', [
            'title' => 'Estado de cuenta predial unificado',
            'panel' => [
                'No. Estado de cuenta' => $account_statement->consecutive,
                'Fecha' => DocumentDate::format($account_statement->created_at),
            ],
        ])
        @include('pdf.document.footer', [
            'document_created_at' => $account_statement->created_at,
            'document_ip' => $account_statement->ip,
            'created_label' => 'Fecha y hora elaboración',
            'printed_label' => 'Fecha y hora impresión',
        ])

        <main>
            <p class="doc-section">A. Información del predio</p>
            <table class="doc-fields">
                <tr>
                    <td>
                        <span class="doc-label">Referencia catastral</span>
                        <span class="doc-value">{{ $property->cadastral_code }}</span>
                    </td>
                    @if($property->registration_number)
                        <td>
                            <span class="doc-label">Matrícula inmobiliaria</span>
                            <span class="doc-value">{{ $property->registration_number }}</span>
                        </td>
                    @endif
                    <td>
                        <span class="doc-label">Total</span>
                        <span class="doc-value">{{ sprintf('%03d', (int) $property->latest_main_owner?->total) }}</span>
                    </td>
                    <td>
                        <span class="doc-label">Orden</span>
                        <span class="doc-value">{{ sprintf('%03d', (int) $property->latest_main_owner?->order) }}</span>
                    </td>
                    <td>
                        <span class="doc-label">Dirección del predio</span>
                        <span class="doc-value">{{ $latestRecord?->address }}</span>
                    </td>
                    <td class="doc-right">
                        <span class="doc-label">Avalúo vigente</span>
                        <span class="doc-value">{{ $money($latestRecord?->appraisal_value) }}</span>
                    </td>
                </tr>
            </table>

            <p class="doc-section">B. Identificación del sujeto pasivo del impuesto predial unificado</p>
            <table class="doc-table">
                <thead>
                    <tr>
                        <th style="text-align: left;">Nombres y apellidos</th>
                        <th style="text-align: left; width: 35%;">Identificación</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($owners as $owner)
                        <tr>
                            <td>{{ $owner->name }}</td>
                            <td>{{ $owner->identification_number }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td>&nbsp;</td>
                            <td>&nbsp;</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>

            <table class="doc-layout">
                <tr>
                    <td style="width: 58%; vertical-align: top; padding-right: 6px;">
                        <p class="doc-section">C. Información sobre área del predio</p>
                        <table class="doc-fields">
                            <tr>
                                <td>
                                    <span class="doc-label">Área del terreno</span>
                                    <span class="doc-value">{{ $latestRecord?->hectares }} Ha - {{ $latestRecord?->square_meters }} m2</span>
                                </td>
                                <td>
                                    <span class="doc-label">Área construida</span>
                                    <span class="doc-value">{{ $latestRecord?->built_area }} m2</span>
                                </td>
                            </tr>
                        </table>
                    </td>
                    <td style="vertical-align: top;">
                        <p class="doc-section">D. Clasificación del predio</p>
                        <table class="doc-fields">
                            <tr>
                                <td>
                                    <span class="doc-label">Tipo de predio</span>
                                    <span class="doc-value">{{ $latestRecord?->property_type?->name }}</span>
                                </td>
                                <td>
                                    <span class="doc-label">Destino socioeconómico</span>
                                    <span class="doc-value">{{ $latestRecord?->economic_destination?->name ?? $latestRecord?->economic_destination_code }}</span>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>

            <p class="doc-section">Estado financiero</p>
            @if($assessments->isEmpty())
                <div class="doc-badge">Sin deuda pendiente</div>
            @else
                @include('pdf.document.liquidation-table', [
                    'assessments' => $assessments,
                    'flags' => $flags,
                    'rows' => $rows,
                    'totals' => null,
                ])
            @endif

            <table class="doc-table">
                <thead>
                    <tr>
                        <th>Total recaudo predial</th>
                        @if($flags['bomberil'])
                            <th>Total bomberil</th>
                        @endif
                        @if($flags['ambiental'])
                            <th>Total ambiental</th>
                        @endif
                        @if($flags['alumbrado'])
                            <th>Total alumbrado</th>
                        @endif
                        <th>Total int. predial</th>
                        <th>Total descuento int. predial</th>
                        <th>Total int. sobretasas (Bom. + Amb.)</th>
                        <th>Total liquidación</th>
                    </tr>
                </thead>
                <tbody>
                    <tr class="doc-totals">
                        <td class="doc-money">{{ $pesos($totals['predial']) }}</td>
                        @if($flags['bomberil'])
                            <td class="doc-money">{{ $pesos($totals['bomberil']) }}</td>
                        @endif
                        @if($flags['ambiental'])
                            <td class="doc-money">{{ $pesos($totals['ambiental']) }}</td>
                        @endif
                        @if($flags['alumbrado'])
                            <td class="doc-money">{{ $pesos($totals['alumbrado']) }}</td>
                        @endif
                        <td class="doc-money">{{ $pesos($totals['predial_intereses']) }}</td>
                        <td class="doc-money">{{ $pesos($totals['predial_descuento_intereses']) }}</td>
                        <td class="doc-money">{{ $pesos($totals['sobretasas_intereses']) }}</td>
                        <td class="doc-money">{{ $pesos($totals['total']) }}</td>
                    </tr>
                </tbody>
            </table>

            @include('pdf.treasury.property-tax.partials.account-statement-note')
        </main>
    </body>
</html>
