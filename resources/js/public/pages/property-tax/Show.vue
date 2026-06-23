<script setup lang="ts">
import { ref, watch } from 'vue';
import { router, useHttp } from '@inertiajs/vue3';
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
import Table from '@/shared/components/Table.vue';
import PaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import { initiate } from '@/actions/App/Public/Http/Controllers/Page/ElectronicPaymentController';
import { formatCurrency, formatFloat, formatDecimal, formatRecordEconomicDestination, formatRecordArea } from '@/public/formatting';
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
];

const taxTabs = [
    { key: 'general', label: 'Periodos a liquidar' },
    { key: 'history', label: 'Liquidaciones generadas' },
];
</script>

<template>
    <Layout>
        <PageContainer>
            <div class="mb-4">
                <h1 class="fw-semibold mb-1">Impuesto Predial</h1>
                <div class="text-muted small">
                    Matrícula Inmobiliaria: {{ property.registration_number ?? 'N/A' }}
                    <br>
                    Cédula Catastral: {{ property.cadastral_code }}
                </div>
            </div>

            <TabNav :tabs="infoTabs" v-model="infoTab" />

            <section v-if="infoTab === 'general'">
                <AppCard v-if="property.latest_record" title="Información vigente" class="mb-4">
                    <FieldGrid>
                        <FieldGroup label="Dirección" :cols="6">
                            {{ property.latest_record.address }}
                        </FieldGroup>

                        <FieldGroup label="Avalúo" :cols="6">
                            {{ formatCurrency(property.latest_record.appraisal_value) }}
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

                <AppCard title="Propietario principal">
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
                    <p v-else class="text-muted mb-0">
                        No hay propietario principal registrado.
                    </p>
                </AppCard>
            </section>

            <section v-if="infoTab === 'records'">
                <AppCard title="Histórico de avalúos" class="mb-4">
                    <FieldGrid class="mb-3">
                        <SearchInput id="filter-record-year" label="Vigencia" :cols="3" v-model="filters.record_year" />
                    </FieldGrid>

                    <Table :headers="['Vigencia', 'Dirección', 'Avalúo', 'Tipo', 'Destino', 'Área terreno', 'Área construida']">
                        <template #rows>
                            <tr v-for="record in records.data" :key="record.id">
                                <td>{{ record.fiscal_year }}</td>
                                <td>{{ record.address }}</td>
                                <td class="text-end">{{ formatCurrency(record.appraisal_value) }}</td>
                                <td>{{ record.property_type?.name }}</td>
                                <td>{{ formatRecordEconomicDestination(record) }}</td>
                                <td>{{ formatRecordArea(record) }}</td>
                                <td>{{ `${formatFloat(record.built_area)} m²` }}</td>
                            </tr>
                        </template>
                    </Table>

                    <PaginatorLinks :paginator="records" />
                </AppCard>
            </section>

            <section v-if="infoTab === 'owners'">
                <AppCard title="Histórico de propietarios">
                    <FieldGrid class="mb-3">
                        <SearchInput id="filter-owner-year" label="Vigencia" :cols="3" v-model="filters.owner_year" />
                        <SearchInput id="filter-owner-name" label="Nombre" :cols="4" v-model="filters.owner_name" />
                        <SearchInput id="filter-owner-id" label="Documento" :cols="4" v-model="filters.owner_identification" />
                    </FieldGrid>

                    <Table :headers="['Vigencia', 'Documento', 'Nombre', 'Principal']">
                        <template #rows>
                            <tr v-for="owner in owners.data" :key="owner.id">
                                <td>{{ owner.fiscal_year }}</td>
                                <td>{{ owner.identification_type }} {{ owner.identification_number }}</td>
                                <td>{{ owner.name }}</td>
                                <td>
                                    <Badge v-if="owner.is_main" label="Sí" variant="primary" />
                                    <span v-else class="text-muted">No</span>
                                </td>
                            </tr>
                        </template>
                    </Table>

                    <PaginatorLinks :paginator="owners" />
                </AppCard>
            </section>

            <div class="my-4">
                <h2 class="fw-semibold mb-1">Periodos a liquidar</h2>
            </div>

            <TabNav :tabs="taxTabs" v-model="taxTab" />

            <section v-if="taxTab === 'general'">
                <div v-if="paymentServices.length > 0" class="mb-4">
                    <div class="d-flex gap-2 align-items-center flex-wrap mb-2">
                        <PayButton
                            v-for="service in paymentServices"
                            :key="service.type"
                            :label="serviceLabel[service.type] ?? 'Pagar'"
                            :pending="paymentPending()"
                            :disabled="selectedYears.length === 0"
                            @click="pay(service.type)"
                        />
                        <span v-if="selectedYears.length === 0 && !paymentPending()" class="text-muted small">
                            Seleccione al menos una vigencia para pagar.
                        </span>
                    </div>
                    <InlineAlert v-if="paymentError" variant="danger">
                        <span class="fw-semibold">Error:</span> {{ paymentError }}
                    </InlineAlert>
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
                                <td align="right">{{ formatCurrency(assessment.record?.appraisal_value) }}</td>
                                <td></td>
                                <td align="right">{{ formatCurrency(assessment.total_interest) }}</td>
                                <td align="right">{{ formatCurrency(assessment.total_interest_discount) }}</td>
                                <td align="right">{{ formatCurrency(assessment.total_incentive_discount) }}</td>
                                <td align="right">{{ formatCurrency(assessment.total) }}</td>
                            </tr>

                            <tr v-for="detail in assessment.details" :key="detail.id">
                                <td></td>
                                <td></td>
                                <td>{{ detail.rate.type }}</td>
                                <td align="right">{{ formatDecimal(detail.rate.value) }} x {{ formatDecimal(detail.rate.divisor) }}</td>
                                <td align="right">{{ formatCurrency(detail.interest) }}</td>
                                <td align="right">{{ formatCurrency(detail.interest_discount) }}</td>
                                <td align="right">{{ formatCurrency(detail.incentive_discount) }}</td>
                                <td align="right">{{ formatCurrency(detail.total) }}</td>
                            </tr>
                        </template>
                    </template>
                </Table>

                <PaginatorLinks :paginator="assessments" />
            </section>

            <section v-if="taxTab === 'history'">
            </section>
        </PageContainer>
    </Layout>
</template>
