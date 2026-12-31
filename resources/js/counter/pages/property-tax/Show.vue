<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useAmountsPreview } from '@/shared/composables/useAmountsPreview';
import { useHoverPopover } from '@/shared/composables/useHoverPopover';
import { Link, router, useHttp } from '@inertiajs/vue3';
import Layout from '@/counter/layouts/Default.vue';
import PageContainer from '@/counter/components/PageContainer.vue';
import AppCard from '@/counter/components/AppCard.vue';
import TabNav from '@/counter/components/TabNav.vue';
import SearchInput from '@/counter/components/SearchInput.vue';
import PayButton from '@/counter/components/PayButton.vue';
import Badge from '@/counter/components/Badge.vue';
import InlineAlert from '@/counter/components/InlineAlert.vue';
import CounterPaginator from '@/counter/components/CounterPaginator.vue';
import { index as homeIndex } from '@/actions/App/Counter/Http/Controllers/Page/HomeController';
import { index as propertyTaxIndex, downloadInvoice, downloadAuthorizedInvoice, downloadAccountStatement, downloadClearanceCertificate } from '@/actions/App/Counter/Http/Controllers/Page/PropertyTaxController';
import { initiate } from '@/actions/App/Counter/Http/Controllers/Page/ElectronicPaymentController';
import { formatCurrency, formatFloat, formatDecimal, formatDate, formatRecordEconomicDestination, formatRecordArea, formatRateType } from '@/counter/formatting';
import { buildCapAndMinValueLines, buildRateExplanationLines, buildRateValueLabel } from '@/shared/formatting/propertyTaxModifiers';
import type { PropertyTaxModifierLookups } from '@/shared/formatting/propertyTaxModifiers';
import type { AmountsPreview } from '@/shared/types/AmountsPreview';
import type { Property } from '@/office/types/treasury/Property';
import type { PropertyRecord } from '@/office/types/treasury/PropertyRecord';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxAssessment } from '@/office/types/treasury/PropertyTaxAssessment';
import type { PropertyTaxAssessmentDetail } from '@/office/types/treasury/PropertyTaxAssessmentDetail';
import type { PropertyTaxInvoice } from '@/office/types/treasury/PropertyTaxInvoice';
import type { PropertyTaxAccountStatement } from '@/office/types/treasury/PropertyTaxAccountStatement';
import type { PropertyTaxClearanceCertificate } from '@/office/types/treasury/PropertyTaxClearanceCertificate';

type PaymentService = { type: string };
type PaymentInitiateResponse = { payment_url: string };

type DocumentRow = {
    id: string;
    type: 'invoice' | 'account_statement' | 'clearance_certificate';
    consecutive: number;
    years: number[];
    date: string;
    amount?: number;
    downloadUrl: string;
    createdAt: string;
};

const props = defineProps<{
    property: Property,
    records: LengthAwarePaginator<PropertyRecord>,
    assessments: PropertyTaxAssessment[],
    preview: AmountsPreview | null,
    paymentServices: PaymentService[],
    invoices: PropertyTaxInvoice[],
    accountStatements: PropertyTaxAccountStatement[],
    clearanceCertificates: PropertyTaxClearanceCertificate[],
    lookups: PropertyTaxModifierLookups,
    title?: string,
}>();

const params = new URLSearchParams(window.location.search);

const infoTab = ref<'general' | 'records'>('general');
const taxTab = ref<'general' | 'history'>('general');

const filters = ref({
    record_year: params.get('record_year') ?? undefined,
});

const selectedYears = ref<number[]>([]);
const paymentError = ref<string | null>(null);

const { hoveredInfo, infoPopoverPos, showInfo, hideInfo } = useHoverPopover();

function showCapPopover(e: MouseEvent, detail: PropertyTaxAssessmentDetail) {
    showInfo(e, 'Topes aplicados', buildCapAndMinValueLines(detail));
}

function showRatePopover(e: MouseEvent, detail: PropertyTaxAssessmentDetail) {
    showInfo(e, 'Por qué esta tarifa', buildRateExplanationLines(detail, props.lookups));
}

function formatRateValueWithDivisor(detail: PropertyTaxAssessmentDetail): string {
    return buildRateValueLabel(detail.concept_rate, formatDecimal);
}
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

const allSelected = computed(() =>
    props.assessments.length > 0 && props.assessments.every(a => selectedYears.value.includes(a.fiscal_year)),
);

function toggleAll() {
    selectedYears.value = allSelected.value ? [] : props.assessments.map(a => a.fiscal_year);
}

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
    router.reload({ data: { ...filters, records: undefined } });
}, { deep: true });

const infoTabs = [
    { key: 'general', label: 'Información general' },
    { key: 'records', label: 'Avalúos' },
];

const taxTabs = [
    { key: 'general', label: 'Periodos a liquidar' },
    { key: 'history', label: 'Liquidaciones generadas' },
];

const { isCurrent } = useAmountsPreview('preview', () => selectedYears.value, () => props.preview?.years);

function formatSelectedTotal(value: number | undefined): string {
    return selectedYears.value.length === 0 || !isCurrent.value ? '—' : formatCurrency(value);
}

const documentBadges: Record<DocumentRow['type'], { label: string; variant: 'primary' | 'secondary' | 'success' }> = {
    invoice: { label: 'Factura', variant: 'primary' },
    account_statement: { label: 'Estado de cuenta', variant: 'secondary' },
    clearance_certificate: { label: 'Paz y salvo', variant: 'success' },
};

const combinedDocuments = computed<DocumentRow[]>(() => {
    const invoiceRows: DocumentRow[] = props.invoices.map(inv => ({
        id: inv.id!,
        type: 'invoice',
        consecutive: inv.consecutive!,
        years: inv.years ?? [],
        date: inv.due_date ?? '',
        amount: inv.amount,
        // Authorized invoices are invoices too; they only download from their own route.
        downloadUrl: inv.kind === 'authorized_invoice'
            ? downloadAuthorizedInvoice({ property: props.property.id!, authorized_invoice: inv.id! }).url
            : downloadInvoice({ property: props.property.id!, invoice: inv.id! }).url,
        createdAt: inv.created_at ?? '',
    }));

    const statementRows: DocumentRow[] = props.accountStatements.map(stmt => ({
        id: stmt.id!,
        type: 'account_statement',
        consecutive: stmt.consecutive!,
        years: stmt.years ?? [],
        date: stmt.valid_before ?? '',
        amount: undefined,
        downloadUrl: downloadAccountStatement({ property: props.property.id!, account_statement: stmt.id! }).url,
        createdAt: stmt.created_at ?? '',
    }));

    const certificateRows: DocumentRow[] = props.clearanceCertificates.map(certificate => ({
        id: certificate.id!,
        type: 'clearance_certificate',
        consecutive: certificate.consecutive!,
        years: [],
        date: certificate.valid_until ?? '',
        amount: undefined,
        downloadUrl: downloadClearanceCertificate({ property: props.property.id!, clearance_certificate: certificate.id! }).url,
        createdAt: certificate.created_at ?? '',
    }));

    return [...invoiceRows, ...statementRows, ...certificateRows]
        .sort((a, b) => new Date(b.createdAt).getTime() - new Date(a.createdAt).getTime());
});
</script>

<template>
    <Layout>
        <PageContainer>
            <nav aria-label="breadcrumb" class="mb-2" style="font-size: 0.8125rem;">
                <Link :href="homeIndex()" class="text-muted-pub text-decoration-none">Inicio</Link>
                <span class="text-muted-pub mx-1">/</span>
                <Link :href="propertyTaxIndex()" class="text-muted-pub text-decoration-none">Impuesto Predial</Link>
                <span class="text-muted-pub mx-1">/</span>
                <span class="text-muted-pub">Detalle</span>
            </nav>

            <div class="page-header">
                <div>
                    <div class="page-eyebrow">Detalle del predio</div>
                    <h1 class="heading-page">{{ property.registration_number ?? 'Sin matrícula' }}</h1>
                    <div class="d-flex flex-wrap gap-3 mt-2 text-muted-pub" style="font-size: 0.8125rem;">
                        <span><i class="bi bi-card-text me-1"></i>Cédula catastral: <span class="text-dark">{{ property.cadastral_code }}</span></span>
                        <span v-if="property.latest_record?.address"><i class="bi bi-geo-alt me-1"></i>{{ property.latest_record.address }}</span>
                    </div>
                </div>
            </div>

            <TabNav :tabs="infoTabs" v-model="infoTab" />

            <div class="mt-3">
                <section v-if="infoTab === 'general'">
                    <div class="row g-3 mb-3">
                        <div class="col-lg-7">
                            <AppCard v-if="property.latest_record" title="Información vigente" icon="house-door" class="h-100">
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="text-muted small">Cédula catastral</label>
                                        <div class="fw-medium">{{ property.cadastral_code }}</div>
                                    </div>

                                    <div class="col-md-6">
                                        <label class="text-muted small">Avalúo catastral</label>
                                        <div class="fw-medium">
                                            <span class="fw-semibold">
                                                {{ formatCurrency(property.latest_record.appraisal_value) }}
                                            </span>
                                        </div>
                                    </div>

                                    <div class="col-md-12">
                                        <label class="text-muted small">Dirección</label>
                                        <div class="fw-medium">{{ property.latest_record.address }}</div>
                                    </div>

                                    <div class="col-md-6">
                                        <label class="text-muted small">Tipo de predio</label>
                                        <div class="fw-medium">{{ property.latest_record.property_type?.name ?? '—' }}</div>
                                    </div>

                                    <div class="col-md-6">
                                        <label class="text-muted small">Destino económico</label>
                                        <div class="fw-medium">{{ formatRecordEconomicDestination(property.latest_record) }}</div>
                                    </div>

                                    <div class="col-md-3">
                                        <label class="text-muted small">Área terreno</label>
                                        <div class="fw-medium">{{ formatRecordArea(property.latest_record) }}</div>
                                    </div>

                                    <div class="col-md-3">
                                        <label class="text-muted small">Área construida</label>
                                        <div class="fw-medium">{{ property.latest_record.built_area
                                            ? `${formatFloat(property.latest_record.built_area)} m²`
                                            : '—'
                                        }}</div>
                                    </div>
                                </div>
                            </AppCard>
                            <InlineAlert v-else variant="secondary" message="No hay información vigente disponible para este predio." />
                        </div>

                        <div class="col-lg-5">
                            <AppCard title="Propietario principal" icon="person-vcard" class="h-100">
                                <div v-if="property.latest_main_owner" class="row g-3">
                                    <div class="col-md-12">
                                        <label class="text-muted small">Nombre</label>
                                        <div class="fw-medium">{{ property.latest_main_owner.name }}</div>
                                    </div>

                                    <div class="col-md-8">
                                        <label class="text-muted small">Documento</label>
                                        <div class="fw-medium">
                                            {{ property.latest_main_owner.identification_type }}
                                            {{ property.latest_main_owner.identification_number }}
                                        </div>
                                    </div>

                                    <div class="col-md-4">
                                        <label class="text-muted small">Orden</label>
                                        <div class="fw-medium">{{ property.latest_main_owner.order }}</div>
                                    </div>
                                </div>
                                <p v-else class="text-muted-pub mb-0">
                                    No hay propietario principal registrado.
                                </p>
                            </AppCard>
                        </div>
                    </div>
                </section>

                <section v-if="infoTab === 'records'">
                    <AppCard title="Histórico de avalúos" icon="clock-history">
                        <div class="row g-3 mb-3">
                            <SearchInput id="filter-record-year" label="Vigencia" :cols="3" v-model="filters.record_year" />
                        </div>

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

                        <CounterPaginator :paginator="records" class="mt-3" />
                    </AppCard>
                </section>
            </div>

            <div class="mt-4 mb-3">
                <h2 class="heading-section">Liquidación</h2>
                <p class="lead-pub mt-1">Selecciona las vigencias que deseas pagar.</p>
            </div>

            <TabNav :tabs="taxTabs" v-model="taxTab" />

            <div class="mt-3">
                <section v-if="taxTab === 'general'">
                    <div class="card-soft mb-3">
                        <div v-if="paymentServices.length > 0" class="d-flex gap-2 align-items-center flex-wrap">
                            <PayButton
                                v-for="service in paymentServices"
                                :key="service.type"
                                :label="serviceLabel[service.type] ?? 'Pagar'"
                                :pending="paymentPending()"
                                :disabled="selectedYears.length === 0"
                                @click="pay(service.type)"
                            />
                            <span v-if="selectedYears.length === 0 && !paymentPending()" class="text-muted-pub" style="font-size: 0.8125rem;">
                                <i class="bi bi-info-circle me-1"></i>
                                Marca las vigencias que deseas pagar y luego haz clic en el botón.
                            </span>
                        </div>
                        <p v-else class="text-muted-pub mb-0" style="font-size: 0.8125rem;">
                            <i class="bi bi-lock me-1"></i>
                            No hay servicio de pago en línea configurado. Comuníquese con la oficina de tesorería.
                        </p>
                        <InlineAlert v-if="paymentError" variant="danger" class="mb-0 mt-2">
                            <span class="fw-semibold">Error:</span> {{ paymentError }}
                        </InlineAlert>
                    </div>

                    <div class="card-soft mb-3">
                        <div class="row g-3">
                            <div class="col-6 col-md">
                                <div class="text-muted-pub" style="font-size: 0.8125rem;">Vigencias seleccionadas</div>
                                <div class="fw-semibold fs-5">{{ selectedYears.length || '—' }}</div>
                            </div>
                            <div class="col-6 col-md">
                                <div class="text-muted-pub" style="font-size: 0.8125rem;">Intereses</div>
                                <div class="fw-semibold fs-5">{{ formatSelectedTotal(preview?.total_interest) }}</div>
                            </div>
                            <div class="col-6 col-md">
                                <div class="text-muted-pub" style="font-size: 0.8125rem;">Desc. interés</div>
                                <div class="fw-semibold fs-5">{{ formatSelectedTotal(preview?.total_interest_discount) }}</div>
                            </div>
                            <div class="col-6 col-md">
                                <div class="text-muted-pub" style="font-size: 0.8125rem;">Desc. incentivo</div>
                                <div class="fw-semibold fs-5">{{ formatSelectedTotal(preview?.total_incentive_discount) }}</div>
                            </div>
                            <div v-if="preview?.administrative_charge" class="col-6 col-md">
                                <div class="text-muted-pub" style="font-size: 0.8125rem;">Cargo administrativo</div>
                                <div class="fw-semibold fs-5">{{ formatSelectedTotal(preview.administrative_charge) }}</div>
                            </div>
                            <div class="col-6 col-md">
                                <div class="text-muted-pub" style="font-size: 0.8125rem;">Total a pagar</div>
                                <div class="fw-bold fs-5 text-accent">{{ formatSelectedTotal(preview?.total) }}</div>
                            </div>
                        </div>
                    </div>

                    <div class="table-pub-wrapper">
                        <div class="table-responsive">
                            <table class="table table-pub align-middle">
                                <thead>
                                    <tr>
                                        <th title="Selecciona las vigencias que deseas incluir en tu pago" style="width: 2.5rem;">
                                            <input
                                                type="checkbox"
                                                class="form-check-input"
                                                :disabled="paymentPending()"
                                                :checked="allSelected"
                                                @change="toggleAll"
                                            >
                                        </th>
                                        <th>Vigencia</th>
                                        <th>Tipo de tasa</th>
                                        <th class="text-end">Avalúo / Valor</th>
                                        <th class="text-end">Interés mora</th>
                                        <th class="text-end">Desc. interés</th>
                                        <th class="text-end">Desc. incentivo</th>
                                        <th class="text-end">Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <template v-for="assessment in assessments" :key="assessment.id">
                                        <tr>
                                            <td>
                                                <input
                                                    type="checkbox"
                                                    class="form-check-input"
                                                    :disabled="paymentPending()"
                                                    :checked="selectedYears.includes(assessment.fiscal_year)"
                                                    @change="toggleYear(assessment.fiscal_year)"
                                                >
                                            </td>
                                            <td>
                                                <div class="fw-semibold">{{ assessment.fiscal_year }}</div>
                                                <div class="text-muted-pub" style="font-size: 0.75rem;">
                                                    {{ assessment.details?.length ?? 0 }} tasa{{ (assessment.details?.length ?? 0) !== 1 ? 's' : '' }}
                                                </div>
                                            </td>
                                            <td class="text-muted-pub fst-italic" style="font-size: 0.8125rem;">Resumen anual</td>
                                            <td class="text-end">{{ formatCurrency(assessment.record?.appraisal_value) }}</td>
                                            <td class="text-end">{{ formatCurrency(preview?.rows[assessment.fiscal_year]?.total_interest) }}</td>
                                            <td class="text-end">{{ formatCurrency(preview?.rows[assessment.fiscal_year]?.total_interest_discount) }}</td>
                                            <td class="text-end">{{ formatCurrency(preview?.rows[assessment.fiscal_year]?.total_incentive_discount) }}</td>
                                            <td class="text-end fw-semibold text-accent">{{ formatCurrency(preview?.rows[assessment.fiscal_year]?.total) }}</td>
                                        </tr>

                                        <tr
                                            v-for="detail in assessment.details"
                                            :key="detail.id"
                                            class="text-muted-pub"
                                            style="font-size: 0.8125rem;"
                                        >
                                            <td></td>
                                            <td class="ps-3">
                                                <i class="bi bi-arrow-return-right opacity-50"></i>
                                            </td>
                                            <td>
                                                <div class="fw-medium">{{ formatRateType(detail.type) }}</div>
                                                <div class="opacity-75">
                                                    {{ formatRateValueWithDivisor(detail) }}
                                                    <i
                                                        class="bi bi-info-circle opacity-75"
                                                        style="cursor: help; font-size: 0.7rem;"
                                                        @mouseenter="(e) => showRatePopover(e as MouseEvent, detail)"
                                                        @mouseleave="hideInfo"
                                                    ></i>
                                                </div>
                                            </td>
                                            <td class="text-end">
                                                <div v-if="detail.gross_value !== null">
                                                    <span class="opacity-75">Bruto:</span> {{ formatCurrency(detail.gross_value) }}
                                                    <i
                                                        v-if="detail.applied_caps?.length || detail.min_value_applied"
                                                        class="bi bi-info-circle opacity-75"
                                                        style="cursor: help; font-size: 0.7rem;"
                                                        @mouseenter="(e) => showCapPopover(e as MouseEvent, detail)"
                                                        @mouseleave="hideInfo"
                                                    ></i>
                                                </div>
                                                <div v-if="detail.net_value !== null">
                                                    <span class="opacity-75">Neto:</span> {{ formatCurrency(detail.net_value) }}
                                                    <i
                                                        v-if="detail.applied_caps?.length || detail.min_value_applied"
                                                        class="bi bi-info-circle opacity-75"
                                                        style="cursor: help; font-size: 0.7rem;"
                                                        @mouseenter="(e) => showCapPopover(e as MouseEvent, detail)"
                                                        @mouseleave="hideInfo"
                                                    ></i>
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
                </section>

                <section v-if="taxTab === 'history'">
                    <div v-if="combinedDocuments.length === 0" class="card-pub text-center py-5">
                        <i class="bi bi-receipt fs-3 text-muted-pub d-block mb-2"></i>
                        <p class="text-muted-pub mb-0" style="font-size: 0.875rem;">No hay liquidaciones generadas todavía.</p>
                    </div>

                    <div v-else class="table-pub-wrapper">
                        <div class="table-responsive">
                            <table class="table table-pub table-hover align-middle">
                                <thead>
                                    <tr>
                                        <th>Tipo</th>
                                        <th>Consecutivo</th>
                                        <th>Vigencias</th>
                                        <th>Fecha</th>
                                        <th class="text-end">Valor</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="doc in combinedDocuments" :key="doc.id">
                                        <td>
                                            <Badge
                                                :label="documentBadges[doc.type].label"
                                                :variant="documentBadges[doc.type].variant"
                                            />
                                        </td>
                                        <td class="fw-medium">{{ doc.consecutive }}</td>
                                        <td>{{ doc.years.length ? doc.years.join(', ') : '—' }}</td>
                                        <td class="text-muted-pub">{{ formatDate(doc.date) }}</td>
                                        <td class="text-end fw-medium">
                                            {{ doc.amount !== undefined ? formatCurrency(doc.amount) : '—' }}
                                        </td>
                                        <td class="text-end">
                                            <a
                                                :href="doc.downloadUrl"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="btn btn-sm btn-outline-secondary"
                                            >
                                                <i class="bi bi-file-earmark-pdf me-1"></i>PDF
                                            </a>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </section>
            </div>
        </PageContainer>
    </Layout>

    <Teleport to="body">
        <div
            v-if="hoveredInfo"
            class="card shadow border small p-2"
            style="position: fixed; z-index: 9999; pointer-events: none; max-width: 260px;"
            :style="{ top: infoPopoverPos.y + 'px', left: infoPopoverPos.x + 'px' }"
        >
            <div class="fw-semibold mb-1">{{ hoveredInfo.title }}</div>
            <div v-for="(line, index) in hoveredInfo.lines" :key="index" class="text-muted mb-1">
                {{ line }}
            </div>
        </div>
    </Teleport>
</template>
