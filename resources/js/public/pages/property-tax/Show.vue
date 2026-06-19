<script setup lang="ts">
import { ref, computed, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import Layout from '@/public/layouts/Default.vue';
import Table from '@/shared/components/Table.vue';
import PaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import type { Property } from '@/private/types/treasury/Property';
import type { PropertyRecord } from '@/private/types/treasury/PropertyRecord';
import type { PropertyOwner } from '@/private/types/treasury/PropertyOwner';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxAssessment } from '@/private/types/treasury/PropertyTaxAssessment';

type PaymentService = { type: string };

const props = defineProps<{
    property: Property,
    records: LengthAwarePaginator<PropertyRecord>,
    owners: LengthAwarePaginator<PropertyOwner>,
    assessments: LengthAwarePaginator<PropertyTaxAssessment>,
    paymentServices: PaymentService[],
    title?: string,
}>();

const infoTab = ref<'general' | 'records' | 'owners'>('general');
const taxTab = ref<'general' | 'history'>('general');
const filters = ref({
    record_year: route().queryParams.record_year || undefined,
    owner_year: route().queryParams.owner_year || undefined,
    owner_name: route().queryParams.owner_name || undefined,
    owner_identification: route().queryParams.owner_identification || undefined
});

const selectedYears = ref<number[]>([]);
const paymentPending = ref(false);
const paymentError = ref<string | null>(null);

const toggleYear = (year: number) => {
    const idx = selectedYears.value.indexOf(year);
    if (idx === -1) {
        selectedYears.value.push(year);
    } else {
        selectedYears.value.splice(idx, 1);
    }
};

const serviceLabel: Record<string, string> = {
    ecollect: 'Pagar con E-Collect',
    wompi: 'Pagar con Wompi',
};

const pay = async (serviceType: string) => {
    if (selectedYears.value.length === 0 || paymentPending.value) {
        return;
    }

    paymentPending.value = true;
    paymentError.value = null;

    try {
        const response = await fetch(route('public.property-tax.payment.initiate', props.property.id), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': decodeURIComponent(
                    document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? ''
                ),
            },
            body: JSON.stringify({
                years: selectedYears.value,
                service_type: serviceType,
            }),
        });

        const data = await response.json();

        if (!response.ok || data.error) {
            paymentError.value = data.error ?? 'Ocurrió un error al iniciar el pago. Intente nuevamente.';
            paymentPending.value = false;
            return;
        }

        if (data.payment_url) {
            // keep spinner visible while the browser navigates to the payment gateway
            window.location.href = data.payment_url;
            return;
        }

        paymentError.value = 'No se recibió una URL de pago. Intente nuevamente.';
        paymentPending.value = false;
    } catch {
        paymentError.value = 'No se pudo conectar con el servicio de pago. Verifique su conexión.';
        paymentPending.value = false;
    }
};

watch(filters, (filters) => {
    router.reload({ data: { ...filters, records: undefined, owners: undefined } })
}, { deep: true });
</script>

<template>
    <Layout>
        <div class="container py-4">
            <div class="mb-4">
                <h1 class="fw-semibold mb-1">
                    Impuesto Predial
                </h1>

                <div class="text-muted small">
                    Matrícula Inmobiliaria: {{ property.registration_number ?? 'N/A' }}
                    <br>
                    Cédula Catastral: {{ property.cadastral_code }}
                </div>
            </div>

            <ul class="nav nav-pills gap-2 mb-4">
                <li class="nav-item">
                    <button class="nav-link" :class="{ active: infoTab === 'general' }" @click="infoTab = 'general'">
                        Información general
                    </button>
                </li>
                <li class="nav-item">
                    <button class="nav-link" :class="{ active: infoTab === 'records' }" @click="infoTab = 'records'">
                        Avalúos
                    </button>
                </li>
                <!--
                <li class="nav-item">
                    <button class="nav-link" :class="{ active: infoTab === 'owners' }" @click="infoTab = 'owners'">
                        Propietarios
                    </button>
                </li>
                -->
            </ul>

            <section v-if="infoTab === 'general'">
                <div v-if="property.latest_record" class="card mb-4 shadow-sm">
                    <div class="card-body">
                        <h5 class="card-title mb-3">Información vigente</h5>

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="text-muted small">Dirección</label>
                                <div class="fw-medium">{{ property.latest_record.address }}</div>
                            </div>

                            <div class="col-md-6">
                                <label class="text-muted small">Avalúo</label>
                                <div class="fw-medium">
                                    {{ $print.numbers.currency(property.latest_record.appraisal_value) }}
                                </div>
                            </div>

                            <div class="col-md-4">
                                <label class="text-muted small">Tipo de predio</label>
                                <div>{{ property.latest_record.property_type?.name }}</div>
                            </div>

                            <div class="col-md-4">
                                <label class="text-muted small">Destino económico</label>
                                <div>{{ $print.properties.recordEconomicDestination(property.latest_record) }}</div>
                            </div>

                            <div class="col-md-4">
                                <label class="text-muted small">Área del terreno</label>
                                <div>{{ $print.properties.recordArea(property.latest_record) }}</div>
                            </div>

                            <div class="col-md-4">
                                <label class="text-muted small">Área construida</label>
                                <div>
                                    {{ property.latest_record.built_area
                                        ? `${$print.numbers.float(property.latest_record.built_area)} m²`
                                        : 'N/A'
                                    }}
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div v-else class="alert alert-secondary">
                    No hay información vigente disponible para este predio.
                </div>

                <div class="card shadow-sm">
                    <div class="card-body">
                        <h5 class="card-title mb-3">Propietario principal</h5>

                        <div v-if="property.latest_main_owner" class="row g-3">
                            <div class="col-md-6">
                                <label class="text-muted small">Nombre completo</label>
                                <div class="fw-medium">
                                    {{ property.latest_main_owner.name }}
                                </div>
                            </div>

                            <div class="col-md-4">
                                <label class="text-muted small">Documento</label>
                                <div>
                                    {{ property.latest_main_owner.identification_type }}
                                    {{ property.latest_main_owner.identification_number }}
                                </div>
                            </div>

                            <div class="col-md-2">
                                <label class="text-muted small">Orden</label>
                                <div>{{ property.latest_main_owner.order }}</div>
                            </div>
                        </div>
                        <div v-else class="text-muted">
                            No hay propietario principal registrado.
                        </div>
                    </div>
                </div>
            </section>

            <section v-if="infoTab === 'records'">
                <div class="card shadow-sm mb-4">
                    <div class="card-body">
                        <h5 class="card-title mb-3">Histórico de avalúos</h5>

                        <div class="row g-3 mb-3">
                            <div class="col-md-3">
                                <label class="form-label small">Vigencia</label>
                                <input type="number" class="form-control form-control-sm"
                                    v-model="filters.record_year">
                            </div>
                        </div>

                        <Table :headers="['Vigencia', 'Dirección', 'Avalúo', 'Tipo', 'Destino', 'Área terreno', 'Área construida']">
                            <template #rows>
                                <tr v-for="record in records.data" :key="record.id">
                                    <td>{{ record.fiscal_year }}</td>
                                    <td>{{ record.address }}</td>
                                    <td class="text-end">
                                        {{ $print.numbers.currency(record.appraisal_value) }}
                                    </td>
                                    <td>{{ record.property_type?.name }}</td>
                                    <td>{{ $print.properties.recordEconomicDestination(record) }}</td>
                                    <td>{{ $print.properties.recordArea(record) }}</td>
                                    <td>{{ `${$print.numbers.float(record.built_area)} m²` }}</td>
                                </tr>
                            </template>
                        </Table>

                        <PaginatorLinks :paginator="records" />
                    </div>
                </div>
            </section>

            <section v-if="infoTab === 'owners'">
                <div class="card shadow-sm">
                    <div class="card-body">
                        <h5 class="card-title mb-3">Histórico de propietarios</h5>

                        <div class="row g-3 mb-3">
                            <div class="col-md-3">
                                <label class="form-label small">Vigencia</label>
                                <input type="number" class="form-control form-control-sm"
                                    v-model="filters.owner_year">
                            </div>

                            <div class="col-md-4">
                                <label class="form-label small">Nombre</label>
                                <input type="text" class="form-control form-control-sm"
                                    v-model="filters.owner_name">
                            </div>

                            <div class="col-md-4">
                                <label class="form-label small">Documento</label>
                                <input type="text" class="form-control form-control-sm"
                                    v-model="filters.owner_identification">
                            </div>
                        </div>

                        <Table :headers="['Vigencia', 'Documento', 'Nombre', 'Principal']">
                            <template #rows>
                                <tr v-for="owner in owners.data" :key="owner.id">
                                    <td>{{ owner.fiscal_year }}</td>
                                    <td>{{ owner.identification_type }} {{ owner.identification_number }}</td>
                                    <td>{{ owner.name }}</td>
                                    <td>
                                        <span v-if="owner.is_main" class="badge bg-primary">
                                            Sí
                                        </span>
                                        <span v-else class="text-muted">No</span>
                                    </td>
                                </tr>
                            </template>
                        </Table>

                        <PaginatorLinks :paginator="owners" />
                    </div>
                </div>
            </section>

            <!-- Start property tax info -->

            <div class="my-4">
                <h2 class="fw-semibold mb-1">
                    Periodos a liquidar
                </h2>
            </div>

            <ul class="nav nav-pills gap-2 mb-4">
                <li class="nav-item">
                    <button class="nav-link" :class="{ active: taxTab === 'general' }" @click="taxTab = 'general'">
                        Periodos a liquidar
                    </button>
                </li>
                <li class="nav-item">
                    <button class="nav-link" :class="{ active: taxTab === 'history' }" @click="taxTab = 'history'">
                        Liquidaciones generadas
                    </button>
                </li>
            </ul>

            <section v-if="taxTab === 'general'">
                <div v-if="paymentServices.length > 0" class="mb-4">
                    <div class="d-flex gap-2 align-items-center flex-wrap mb-2">
                        <button
                            v-for="service in paymentServices"
                            :key="service.type"
                            type="button"
                            class="btn btn-outline-success"
                            :disabled="selectedYears.length === 0 || paymentPending"
                            @click="pay(service.type)"
                        >
                            <span v-if="paymentPending" class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>
                            {{ paymentPending ? 'Procesando…' : (serviceLabel[service.type] ?? 'Pagar') }}
                        </button>
                        <span v-if="selectedYears.length === 0 && !paymentPending" class="text-muted small">
                            Seleccione al menos una vigencia para pagar.
                        </span>
                    </div>
                    <div v-if="paymentError" class="alert alert-danger alert-sm py-2 px-3 mb-0 d-flex align-items-start gap-2">
                        <span class="fw-semibold">Error:</span>
                        <span>{{ paymentError }}</span>
                    </div>
                </div>

                <Table :headers="['', 'Vigencia', 'Avalúo', 'Tasa', 'Interes', 'Desc. Interes', 'Desc. Incentivo', 'Total']">
                    <template #rows>
                        <template v-for="assessment in assessments.data" :key="assessment.id">
                            <tr>
                                <td>
                                    <input
                                        v-if="paymentServices.length > 0"
                                        type="checkbox"
                                        class="form-check-input"
                                        :checked="selectedYears.includes(assessment.fiscal_year)"
                                        @change="toggleYear(assessment.fiscal_year)"
                                    >
                                </td>
                                <td>{{ assessment.fiscal_year }}</td>
                                <td align="right">{{ $print.numbers.currency(assessment.record?.appraisal_value) }}</td>
                                <td></td>
                                <td align="right">{{ $print.numbers.currency(assessment.total_interest) }}</td>
                                <td align="right">{{ $print.numbers.currency(assessment.total_interest_discount) }}</td>
                                <td align="right">{{ $print.numbers.currency(assessment.total_incentive_discount) }}</td>
                                <td align="right">{{ $print.numbers.currency(assessment.total) }}</td>
                            </tr>

                            <tr v-for="detail in assessment.details">
                                <td></td>
                                <td></td>
                                <td>{{ detail.rate.type }}</td>
                                <td align="right">{{ $print.numbers.decimal(detail.rate.value) }} x {{ $print.numbers.decimal(detail.rate.divisor) }}</td>
                                <td align="right">{{ $print.numbers.currency(detail.interest) }}</td>
                                <td align="right">{{ $print.numbers.currency(detail.interest_discount) }}</td>
                                <td align="right">{{ $print.numbers.currency(detail.incentive_discount) }}</td>
                                <td align="right">{{ $print.numbers.currency(detail.total) }}</td>
                            </tr>
                        </template>
                    </template>
                </Table>

                <PaginatorLinks :paginator="assessments" />
            </section>

            <section v-if="taxTab === 'history'">

            </section>
        </div>
    </Layout>
</template>
