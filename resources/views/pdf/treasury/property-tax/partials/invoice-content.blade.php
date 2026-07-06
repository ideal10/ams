
    <div id="page-header" class="clearfix">
        <div class="header-right">
            Factura #{{ $invoice->consecutive }}<br>
            {{ $property->cadastral_code }}
        </div>
        <span class="title">Factura Predial</span>
        <span class="subtitle">Impuesto Predial Unificado</span>
    </div>

    <div id="page-footer" class="clearfix">
        <span class="footer-left">
            Factura #{{ $invoice->consecutive }} — {{ $property->cadastral_code }}
        </span>
        <span class="footer-right">
            Generada el {{ $invoice->created_at?->format('d/m/Y H:i') }}
        </span>
    </div>

    <table class="meta-table">
        <tr>
            <td>
                <dl>
                    <dt>Código catastral</dt>
                    <dd>{{ $property->cadastral_code }}</dd>
                    @if($property->registration_number)
                        <dt>No. matrícula</dt>
                        <dd>{{ $property->registration_number }}</dd>
                    @endif
                    @if($property->latest_record?->address)
                        <dt>Dirección</dt>
                        <dd>{{ $property->latest_record->address }}</dd>
                    @endif
                </dl>
            </td>
            <td>
                <dl>
                    <dt>Consecutivo</dt>
                    <dd>#{{ $invoice->consecutive }}</dd>
                    <dt>Vigencias</dt>
                    <dd>{{ implode(', ', $invoice->years ?? []) }}</dd>
                    <dt>Fecha límite de pago</dt>
                    <dd>{{ $invoice->due_date?->format('d/m/Y') }}</dd>
                    <dt>Estado</dt>
                    <dd>
                        @if($invoice->paid_at)
                            <span class="badge badge-success">Pagada</span>
                        @elseif($invoice->deleted_at)
                            <span class="badge badge-secondary">Anulada</span>
                        @else
                            <span class="badge badge-warning">Pendiente</span>
                        @endif
                    </dd>
                </dl>
            </td>
        </tr>
    </table>

    <table class="property-info">
        <tr>
            <td style="width: 40%">
                <span class="info-label">Propietario</span>
                {{ $property->latest_main_owner?->name ?? '—' }}
            </td>
            <td style="width: 25%">
                <span class="info-label">Identificación</span>
                {{ $property->latest_main_owner ? (($property->latest_main_owner->identification_type ? strtoupper($property->latest_main_owner->identification_type->value) . ' ' : '') . $property->latest_main_owner->identification_number) : '—' }}
            </td>
            <td style="width: 20%">
                <span class="info-label">Área del terreno</span>
                @if($property->latest_record?->hectares || $property->latest_record?->square_meters)
                    {{ $property->latest_record->hectares ? number_format($property->latest_record->hectares, 4) . ' Ha' : '' }}
                    {{ $property->latest_record->square_meters ? '— ' . number_format($property->latest_record->square_meters, 2) . ' m²' : '' }}
                @else
                    —
                @endif
            </td>
            <td style="width: 15%">
                <span class="info-label">Área construida</span>
                {{ $property->latest_record?->built_area ? number_format($property->latest_record->built_area, 2) . ' m²' : '—' }}
            </td>
        </tr>
    </table>

    @foreach($invoice->assessments as $assessment)
        <table class="assessment">
            <thead>
                <tr>
                    <th colspan="6">
                        Liquidación — Vigencia {{ $assessment->fiscal_year }}
                        @if($assessment->record?->appraisal_value)
                            &nbsp;&nbsp;|&nbsp;&nbsp; Avalúo: ${{ number_format($assessment->record->appraisal_value, 0, ',', '.') }}
                        @endif
                    </th>
                </tr>
                <tr>
                    <th>Concepto</th>
                    <th>Valor bruto</th>
                    <th>Valor</th>
                    <th>Dto. incentivo</th>
                    <th>Interés</th>
                    <th>Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach($assessment->details as $detail)
                    <tr>
                        <td>{{ ['property' => 'Predial', 'fire_department' => 'Bomberos', 'environmental' => 'Ambiental', 'street_lighting' => 'Alumbrado público'][$detail->type] ?? $detail->type }}</td>
                        <td>{{ number_format($detail->gross_value ?? 0, 0, ',', '.') }}</td>
                        <td>{{ number_format($detail->value, 0, ',', '.') }}</td>
                        <td>{{ number_format($detail->incentive_discount ?? 0, 0, ',', '.') }}</td>
                        <td>{{ number_format($detail->interest ?? 0, 0, ',', '.') }}</td>
                        <td>{{ number_format($detail->total, 0, ',', '.') }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="3">Subtotal vigencia {{ $assessment->fiscal_year }}</td>
                    <td>{{ number_format($assessment->total_incentive_discount, 0, ',', '.') }}</td>
                    <td>{{ number_format($assessment->total_interest, 0, ',', '.') }}</td>
                    <td>{{ number_format($assessment->total, 0, ',', '.') }}</td>
                </tr>
            </tfoot>
        </table>
    @endforeach

    <div class="summary">
        @if($invoice->administrative_charge)
            <p style="margin:0 0 3pt;">Cargo administrativo: <strong>{{ number_format($invoice->administrative_charge, 0, ',', '.') }}</strong></p>
        @endif
        <p class="grand-total">Total factura: {{ number_format($invoice->amount, 0, ',', '.') }}</p>
        <p class="generated-at">Generada el {{ $invoice->created_at?->format('d/m/Y H:i') }}</p>
    </div>
