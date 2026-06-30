<script setup lang="ts">
import { ref, watch } from 'vue';
import { Link, router, useHttp } from '@inertiajs/vue3';
import Layout from '@/public/layouts/Default.vue';
import PageContainer from '@/public/components/PageContainer.vue';
import AppCard from '@/public/components/AppCard.vue';
import TabNav from '@/public/components/TabNav.vue';
import FieldGroup from '@/public/components/FieldGroup.vue';
import FieldGrid from '@/public/components/FieldGrid.vue';
import SearchInput from '@/public/components/SearchInput.vue';
import PayButton from '@/public/components/PayButton.vue';
import Badge from '@/public/components/Badge.vue';
import InlineAlert from '@/public/components/InlineAlert.vue';
import PublicPaginator from '@/public/components/PublicPaginator.vue';
import { index as propertyTaxIndex } from '@/actions/App/Public/Http/Controllers/Page/PropertyTaxController';
import { initiate } from '@/actions/App/Public/Http/Controllers/Page/ElectronicPaymentController';
import { formatCurrency, formatFloat, formatDecimal, formatRecordEconomicDestination, formatRecordArea, formatRateType } from '@/public/formatting';
import type { Property } from '@/private/types/treasury/Property';
import type { PropertyRecord } from '@/private/types/treasury/PropertyRecord';
import type { PropertyOwner } from '@/private/types/treasury/PropertyOwner';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxAssessment } from '@/private/types/treasury/PropertyTaxAssessment';

type PaymentService = { type: string };
type PaymentInitiateResponse = { payment_url: string };

const props = defineProps<{
    property: Property,
    records: LengthAwarePaginator<PropertyRecord>,
    owners: LengthAwarePaginator<PropertyOwner>,
    assessments: LengthAwarePaginator<PropertyTaxAssessment>,
    paymentServices: PaymentService[],
    title?: string,
}>();

const params = new URLSearchParams(window.location.search);

const infoTab = ref<'general' | 'records' | 'owners'>('general');
const taxTab = ref<'general' | 'history'>('general');

const filters = ref({
    record_year: params.get('record_year') ?? undefined,
    owner_year: params.get('owner_year') ?? undefined,
    owner_name: params.get('owner_name') ?? undefined,
    owner_identification: params.get('owner_identification') ?? undefined,
});

const selectedYears = ref<number[]>([]);
const paymentError = ref<string | null>(null);
const navigatingToGateway = ref(false);

const paymentHttp = useHttp({ years: [] as number[], service_type: '' });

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

const paymentPending = () => paymentHttp.processing || navigatingToGateway.value;

const pay = async (serviceType: string) => {
    if (selectedYears.value.length === 0 || paymentPending()) {
        return;
    }

    paymentError.value = null;
    paymentHttp.years = selectedYears.value;
    paymentHttp.service_type = serviceType;

    try {
        await paymentHttp.post<PaymentInitiateResponse>(initiate(props.property.id!).url, {
            onSuccess: (data) => {
                navigatingToGateway.value = true;
                window.location.href = data.payment_url;
            },
            onError: () => {
                paymentError.value = 'Verifique los años seleccionados e intente nuevamente.';
            },
        });
    } catch (error: unknown) {
        const httpError = error as { response?: { data?: string } };
        const data = httpError?.response?.data ? JSON.parse(httpError.response.data) : null;
        paymentError.value = data?.error ?? 'No se pudo conectar con el servicio de pago. Verifique su conexión.';
    }
};

watch(filters, (filters) => {
    router.reload({ data: { ...filters, records: undefined, owners: undefined } });
}, { deep: true });

const infoTabs = [
    { key: 'general', label: 'Información general' },
    { key: 'records', label: 'Avalúos' },
    { key: 'owners', label: 'Propietarios' },
];

const taxTabs = [
    { key: 'general', label: 'Periodos a liquidar' },
    { key: 'history', label: 'Liquidaciones generadas' },
];
</script>

<template>
    <Layout>
        <PageContainer>
            <Link :href="propertyTaxIndex().url" class="link-arrow mb-3 d-inline-flex">
                <i class="bi bi-arrow-left"></i>
                Volver a la búsqueda
            </Link>

            <div class="card-pub mb-4">
                <span class="kicker">Detalle del predio</span>
                <h1 class="heading-section mb-3">Impuesto Predial</h1>
                <div class="d-flex flex-wrap gap-4">
                    <div>
                        <div class="text-muted-pub small mb-1">
                            <i class="bi bi-hash me-1"></i>Matrícula Inmobiliaria
                        </div>
                        <div class="fw-semibold">{{ property.registration_number ?? 'N/A' }}</div>
                    </div>
                    <div>
                        <div class="text-muted-pub small mb-1">
                            <i class="bi bi-card-text me-1"></i>Cédula Catastral
                        </div>
                        <div class="fw-semibold">{{ property.cadastral_code }}</div>
                    </div>
                </div>
            </div>

            <TabNav :tabs="infoTabs" v-model="infoTab" />

            <section v-if="infoTab === 'general'">
                <AppCard v-if="property.latest_record" title="Información vigente" icon="house-door" class="mb-4">
                    <FieldGrid>
                        <FieldGroup label="Dirección" :cols="6">
                            {{ property.latest_record.address }}
                        </FieldGroup>

                        <FieldGroup label="Avalúo" :cols="6">
                            <span class="text-accent fw-bold fs-5">
                                {{ formatCurrency(property.latest_record.appraisal_value) }}
                            </span>
                        </FieldGroup>

                        <FieldGroup label="Tipo de predio" :cols="4">
                            {{ property.latest_record.property_type?.name }}
                        </FieldGroup>

                        <FieldGroup label="Destino económico" :cols="4">
                            {{ formatRecordEconomicDestination(property.latest_record) }}
                        </FieldGroup>

                        <FieldGroup label="Área del terreno" :cols="4">
                            {{ formatRecordArea(property.latest_record) }}
                        </FieldGroup>

                        <FieldGroup label="Área construida" :cols="4">
                            {{ property.latest_record.built_area
                                ? `${formatFloat(property.latest_record.built_area)} m²`
                                : 'N/A'
                            }}
                        </FieldGroup>
                    </FieldGrid>
                </AppCard>
                <InlineAlert v-else variant="secondary" message="No hay información vigente disponible para este predio." class="mb-4" />

                <AppCard title="Propietario principal" icon="person-vcard">
                    <FieldGrid v-if="property.latest_main_owner">
                        <FieldGroup label="Nombre completo" :cols="6">
                            {{ property.latest_main_owner.name }}
                        </FieldGroup>

                        <FieldGroup label="Documento" :cols="4">
                            {{ property.latest_main_owner.identification_type }}
                            {{ property.latest_main_owner.identification_number }}
                        </FieldGroup>

                        <FieldGroup label="Orden" :cols="2">
                            {{ property.latest_main_owner.order }}
                        </FieldGroup>
                    </FieldGrid>
                    <p v-else class="text-muted-pub mb-0">
                        No hay propietario principal registrado.
                    </p>
                </AppCard>
            </section>

            <section v-if="infoTab === 'records'">
                <AppCard title="Histórico de avalúos" icon="clock-history" class="mb-4">
                    <FieldGrid class="mb-3">
                        <SearchInput id="filter-record-year" label="Vigencia" :cols="3" v-model="filters.record_year" />
                    </FieldGrid>

                    <div class="table-pub-wrapper">
                        <div class="table-responsive">
                            <table class="table table-pub table-hover align-middle">
                                <thead>
                                    <tr>
                                        <th>Vigencia</th>
                                        <th>Dirección</th>
                                        <th class="text-end">Avalúo</th>
                                        <th>Tipo</th>
                                        <th>Destino</th>
                                        <th>Área terreno</th>
                                        <th>Área construida</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="record in records.data" :key="record.id">
                                        <td>{{ record.fiscal_year }}</td>
                                        <td>{{ record.address }}</td>
                                        <td class="text-end fw-medium">{{ formatCurrency(record.appraisal_value) }}</td>
                                        <td>{{ record.property_type?.name }}</td>
                                        <td>{{ formatRecordEconomicDestination(record) }}</td>
                                        <td>{{ formatRecordArea(record) }}</td>
                                        <td>{{ `${formatFloat(record.built_area)} m²` }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <PublicPaginator :paginator="records" class="mt-3" />
                </AppCard>
            </section>

            <section v-if="infoTab === 'owners'">
                <AppCard title="Histórico de propietarios" icon="people">
                    <FieldGrid class="mb-3">
                        <SearchInput id="filter-owner-year" label="Vigencia" :cols="3" v-model="filters.owner_year" />
                        <SearchInput id="filter-owner-name" label="Nombre" :cols="4" v-model="filters.owner_name" />
                        <SearchInput id="filter-owner-id" label="Documento" :cols="4" v-model="filters.owner_identification" />
                    </FieldGrid>

                    <div class="table-pub-wrapper">
                        <div class="table-responsive">
                            <table class="table table-pub table-hover align-middle">
                                <thead>
                                    <tr>
                                        <th>Vigencia</th>
                                        <th>Documento</th>
                                        <th>Nombre</th>
                                        <th>Principal</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="owner in owners.data" :key="owner.id">
                                        <td>{{ owner.fiscal_year }}</td>
                                        <td>{{ owner.identification_type }} {{ owner.identification_number }}</td>
                                        <td>{{ owner.name }}</td>
                                        <td>
                                            <Badge v-if="owner.is_main" label="Sí" variant="success" />
                                            <span v-else class="text-muted-pub">No</span>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <PublicPaginator :paginator="owners" class="mt-3" />
                </AppCard>
            </section>

            <div class="my-4">
                <h2 class="heading-section mb-1">Periodos a liquidar</h2>
                <p class="text-muted-pub mb-0">Selecciona las vigencias que deseas pagar.</p>
            </div>

            <TabNav :tabs="taxTabs" v-model="taxTab" />

            <section v-if="taxTab === 'general'">
                <!-- Payment action bar -->
                <div class="card-soft mb-4">
                    <div v-if="paymentServices.length > 0" class="d-flex gap-2 align-items-center flex-wrap mb-2">
                        <PayButton
                            v-for="service in paymentServices"
                            :key="service.type"
                            :label="serviceLabel[service.type] ?? 'Pagar'"
                            :pending="paymentPending()"
                            :disabled="selectedYears.length === 0"
                            @click="pay(service.type)"
                        />
                        <span v-if="selectedYears.length === 0 && !paymentPending()" class="text-muted-pub small">
                            <i class="bi bi-info-circle me-1"></i>
                            Marca las vigencias que deseas pagar y luego haz clic en el botón.
                        </span>
                    </div>
                    <p v-else class="text-muted-pub small mb-0">
                        <i class="bi bi-lock me-1"></i>
                        No hay servicio de pago en línea configurado. Comuníquese con la oficina de tesorería.
                    </p>
                    <InlineAlert v-if="paymentError" variant="danger" class="mb-0 mt-2">
                        <span class="fw-semibold">Error:</span> {{ paymentError }}
                    </InlineAlert>
                </div>

                <!-- Table legend -->
                <div class="d-flex flex-wrap gap-3 small text-muted-pub mb-3 px-1">
                    <span>
                        <i class="bi bi-square-fill me-1" style="color: var(--pub-emerald-600);"></i>
                        Fila de vigencia — resumen anual: avalúo, intereses y <strong>total a pagar</strong>
                    </span>
                    <span>
                        <i class="bi bi-arrow-return-right me-1"></i>
                        Fila de tasa — desglose por componente: valor bruto → neto → subtotal
                    </span>
                </div>

                <div class="table-pub-wrapper">
                    <div class="table-responsive">
                        <table class="table table-pub align-middle">
                            <thead>
                                <tr>
                                    <th title="Selecciona las vigencias que deseas incluir en tu pago">
                                        <i class="bi bi-check2-square"></i>
                                    </th>
                                    <th>Vigencia</th>
                                    <th>Tipo de tasa</th>
                                    <th class="text-end" title="Avalúo catastral vigente (fila de vigencia) · Valor bruto y neto calculados por la tasa (fila de tasa)">
                                        Avalúo / Valor
                                    </th>
                                    <th class="text-end" title="Interés por mora calculado sobre el valor neto">Interés mora</th>
                                    <th class="text-end" title="Descuento aplicado sobre el interés por mora">Desc. interés</th>
                                    <th class="text-end" title="Descuento por incentivo tributario aplicado al valor base">Desc. incentivo</th>
                                    <th class="text-end">Total a pagar</th>
                                </tr>
                            </thead>
                            <tbody>
                                <template v-for="assessment in assessments.data" :key="assessment.id">
                                    <!-- Year summary row -->
                                    <tr>
                                        <td>
                                            <input
                                                type="checkbox"
                                                class="form-check-input"
                                                :disabled="paymentServices.length === 0 || paymentPending()"
                                                :checked="selectedYears.includes(assessment.fiscal_year)"
                                                @change="toggleYear(assessment.fiscal_year)"
                                            >
                                        </td>
                                        <td>
                                            <div class="fw-bold">{{ assessment.fiscal_year }}</div>
                                            <div class="text-muted-pub small">
                                                {{ assessment.details?.length ?? 0 }} tasa{{ (assessment.details?.length ?? 0) !== 1 ? 's' : '' }} aplicada{{ (assessment.details?.length ?? 0) !== 1 ? 's' : '' }}
                                            </div>
                                        </td>
                                        <td class="text-muted-pub fst-italic small">Resumen anual</td>
                                        <td class="text-end">{{ formatCurrency(assessment.record?.appraisal_value) }}</td>
                                        <td class="text-end">{{ formatCurrency(assessment.total_interest) }}</td>
                                        <td class="text-end">{{ formatCurrency(assessment.total_interest_discount) }}</td>
                                        <td class="text-end">{{ formatCurrency(assessment.total_incentive_discount) }}</td>
                                        <td class="text-end fw-bold text-accent">{{ formatCurrency(assessment.total) }}</td>
                                    </tr>

                                    <!-- Rate detail rows -->
                                    <tr
                                        v-for="detail in assessment.details"
                                        :key="detail.id"
                                        class="text-muted-pub small"
                                    >
                                        <td></td>
                                        <td class="ps-3">
                                            <i class="bi bi-arrow-return-right opacity-50"></i>
                                        </td>
                                        <td>
                                            <div class="fw-medium">{{ formatRateType(detail.rate.type) }}</div>
                                            <div class="opacity-75">
                                                {{ formatDecimal(detail.rate.value) }}<span v-if="detail.rate.divisor"> ÷ {{ formatDecimal(detail.rate.divisor) }}</span>
                                            </div>
                                        </td>
                                        <td class="text-end">
                                            <div v-if="detail.gross_value !== null">
                                                <span class="opacity-75">Bruto:</span> {{ formatCurrency(detail.gross_value) }}
                                            </div>
                                            <div v-if="detail.net_value !== null">
                                                <span class="opacity-75">Neto:</span> {{ formatCurrency(detail.net_value) }}
                                            </div>
                                        </td>
                                        <td class="text-end">{{ formatCurrency(detail.interest) }}</td>
                                        <td class="text-end">{{ formatCurrency(detail.interest_discount) }}</td>
                                        <td class="text-end">{{ formatCurrency(detail.incentive_discount) }}</td>
                                        <td class="text-end fw-medium">{{ formatCurrency(detail.total) }}</td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </div>

                <PublicPaginator :paginator="assessments" class="mt-3" />
            </section>

            <section v-if="taxTab === 'history'">
                <div class="card-pub text-center py-5">
                    <i class="bi bi-receipt fs-1 text-muted-pub d-block mb-2"></i>
                    <p class="text-muted-pub mb-0">No hay liquidaciones generadas todavía.</p>
                </div>
            </section>
        </PageContainer>
    </Layout>
</template>
