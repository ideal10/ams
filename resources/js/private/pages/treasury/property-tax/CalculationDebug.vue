<script setup lang="ts">
import { reactive } from 'vue';
import { router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/PropertyTax.vue';
import { show } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/CalculationDebugController';

type Json = Record<string, any>;

type YearReport = {
    fiscal_year: number;
    status: 'calculated' | 'error';
    error: string | null;
    record: Json;
    is_paid: boolean;
    is_settled: boolean;
    versions: Array<{ id: string; created_at: string | null; paid_at: string | null; is_used: boolean }>;
    context: Json | null;
    totals: Record<string, string> | null;
    details: Json[];
    persisted_assessment: { id: string; total: string; created_at: string | null } | null;
};

const { property, inspection } = defineProps<{
    property: { id: string; cadastral_code: string; registration_number: string | null };
    inspection: {
        now: string;
        to: string;
        options: Record<string, boolean>;
        years: YearReport[];
    };
}>();

const form = reactive({
    now: inspection.now.slice(0, 10),
    to: inspection.to.slice(0, 10),
    interest_enabled: inspection.options.interest_enabled,
    incentive_discount_enabled: inspection.options.incentive_discount_enabled,
    interest_discount_enabled: inspection.options.interest_discount_enabled,
    years: '',
});

function run() {
    const years = form.years
        .split(/[\s,]+/)
        .filter((y) => /^\d{4}$/.test(y))
        .map(Number);

    router.get(
        show(property.id).url,
        {
            now: form.now || undefined,
            to: form.to || undefined,
            interest_enabled: form.interest_enabled ? 1 : 0,
            incentive_discount_enabled: form.incentive_discount_enabled ? 1 : 0,
            interest_discount_enabled: form.interest_discount_enabled ? 1 : 0,
            years: years.length ? years : undefined,
        },
        { preserveScroll: true, preserveState: true },
    );
}

const totalLabels: Record<string, string> = {
    value: 'Impuesto',
    incentive_discount: 'Dto. incentivo',
    interest: 'Intereses',
    interest_discount: 'Dto. interés',
    total: 'Total',
};

// Debug screen: show the exact decimal string the calculator produced, without whole-peso rounding.
const money = (value: string | null | undefined) => (value === null || value === undefined ? '—' : `$ ${value}`);

const pretty = (value: unknown) => JSON.stringify(value, null, 2);
</script>

<template>
    <Layout title="Depuración del cálculo predial">
        <div class="alert alert-warning py-2">
            Pantalla de desarrollo: calcula todas las vigencias del predio (pagadas o no) sin guardar nada.
        </div>

        <div class="card mb-3">
            <div class="card-header">Predio {{ property.cadastral_code }}</div>
            <form class="card-body row g-3" @submit.prevent="run">
                <div class="col-md-3">
                    <label class="form-label" for="dbg-now">Fecha de cálculo (now)</label>
                    <input id="dbg-now" v-model="form.now" type="date" class="form-control" />
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="dbg-to">Intereses hasta (to)</label>
                    <input id="dbg-to" v-model="form.to" type="date" class="form-control" />
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="dbg-years">Vigencias a mostrar</label>
                    <input id="dbg-years" v-model="form.years" class="form-control" placeholder="todas (ej. 2022, 2023)" />
                </div>
                <div class="col-md-3 d-flex flex-column justify-content-end">
                    <div class="form-check">
                        <input id="dbg-interest" v-model="form.interest_enabled" type="checkbox" class="form-check-input" />
                        <label class="form-check-label" for="dbg-interest">Intereses</label>
                    </div>
                    <div class="form-check">
                        <input id="dbg-incentive" v-model="form.incentive_discount_enabled" type="checkbox" class="form-check-input" />
                        <label class="form-check-label" for="dbg-incentive">Descuento por incentivo</label>
                    </div>
                    <div class="form-check">
                        <input id="dbg-interest-discount" v-model="form.interest_discount_enabled" type="checkbox" class="form-check-input" />
                        <label class="form-check-label" for="dbg-interest-discount">Descuento de intereses</label>
                    </div>
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-primary btn-sm">Calcular</button>
                </div>
            </form>
        </div>

        <div v-for="year in inspection.years" :key="year.fiscal_year" class="card mb-3">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>
                    Vigencia {{ year.fiscal_year }}
                    <span v-if="year.is_paid" class="badge text-bg-success ms-2">Pagada</span>
                    <span v-if="year.is_settled" class="badge text-bg-info ms-2">Saldada</span>
                    <span v-else class="badge text-bg-secondary ms-2">Pendiente</span>
                    <span v-if="year.status === 'error'" class="badge text-bg-danger ms-2">Error</span>
                    <span v-if="year.versions.length > 1" class="badge text-bg-info ms-2">
                        {{ year.versions.length }} versiones
                    </span>
                </span>
                <strong v-if="year.totals">{{ money(year.totals.total) }}</strong>
            </div>

            <div class="card-body">
                <div v-if="year.error" class="alert alert-danger py-2">{{ year.error }}</div>

                <template v-if="year.totals && year.context">
                    <div class="table-responsive mb-3">
                        <table class="table table-sm mb-0">
                            <thead>
                                <tr>
                                    <th>Concepto</th>
                                    <th>Tarifa</th>
                                    <th>Bruto</th>
                                    <th>Valor</th>
                                    <th>Dto. incentivo</th>
                                    <th>Neto</th>
                                    <th>Intereses</th>
                                    <th>Dto. interés</th>
                                    <th>Total</th>
                                    <th>Topes</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="detail in year.details" :key="detail.type">
                                    <td>{{ detail.type }}</td>
                                    <td>{{ detail.concept_rate.value }} / {{ detail.concept_rate.divisor }}</td>
                                    <td>{{ money(detail.gross_value) }}</td>
                                    <td>{{ money(detail.value) }}</td>
                                    <td>{{ detail.incentive_discount === null ? '—' : money(detail.incentive_discount) }}</td>
                                    <td>{{ money(detail.net_value) }}</td>
                                    <td>{{ detail.interest === null ? '—' : money(detail.interest) }}</td>
                                    <td>{{ detail.interest_discount === null ? '—' : money(detail.interest_discount) }}</td>
                                    <td class="fw-bold">{{ money(detail.total) }}</td>
                                    <td>
                                        <span v-if="!detail.applied_caps.length">—</span>
                                        <span v-for="(cap, i) in detail.applied_caps" :key="i" class="badge text-bg-warning me-1">
                                            {{ cap.label }}
                                        </span>
                                    </td>
                                </tr>
                            </tbody>
                            <tfoot>
                                <tr>
                                    <th v-for="(label, key) in totalLabels" :key="key" colspan="1">
                                        {{ label }}: {{ money(year.totals[key]) }}
                                    </th>
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    <p class="small text-muted mb-2">
                        Vigencia anterior usada como base de topes:
                        <strong>{{ year.context.previous_year?.fiscal_year ?? 'ninguna (sin topes)' }}</strong>
                        · Estatuto: <strong>{{ year.context.statute.name }}</strong>
                        · Intereses {{ year.context.flags.interest_enabled ? 'activos' : 'inactivos' }}
                        <template v-if="year.context.interest">
                            ({{ year.context.interest.days_of_delay }} días de mora)
                        </template>
                        · Dto. incentivo {{ year.context.flags.incentive_discount_enabled ? 'activo' : 'inactivo' }}
                        · Dto. interés {{ year.context.flags.interest_discount_enabled ? 'activo' : 'inactivo' }}
                    </p>
                    <p v-if="year.persisted_assessment" class="small text-muted mb-2">
                        Liquidación guardada: {{ money(year.persisted_assessment.total) }}
                        ({{ year.persisted_assessment.created_at }})
                        <span
                            v-if="year.persisted_assessment.total !== year.totals.total"
                            class="badge text-bg-warning ms-1"
                        >
                            difiere del cálculo actual
                        </span>
                    </p>
                </template>

                <details class="mb-2">
                    <summary>Registro del predio y versiones</summary>
                    <pre class="small mb-0">{{ pretty({ record: year.record, versions: year.versions }) }}</pre>
                </details>
                <details v-if="year.context" class="mb-2">
                    <summary>Contexto resuelto (estatuto, conceptos, descuentos, intereses)</summary>
                    <pre class="small mb-0">{{ pretty(year.context) }}</pre>
                </details>
                <details v-if="year.details.length">
                    <summary>Detalles completos (JSON)</summary>
                    <pre class="small mb-0">{{ pretty(year.details) }}</pre>
                </details>
            </div>
        </div>

        <p v-if="!inspection.years.length" class="text-muted">El predio no tiene registros para las vigencias solicitadas.</p>
    </Layout>
</template>
