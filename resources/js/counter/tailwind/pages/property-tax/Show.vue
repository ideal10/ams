<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useAmountsPreview } from '@/shared/composables/useAmountsPreview';
import { useHoverPopover } from '@/shared/composables/useHoverPopover';
import { Link, router, useHttp } from '@inertiajs/vue3';
import Layout from '@/counter/tailwind/layouts/Default.vue';
import PageContainer from '@/counter/tailwind/components/PageContainer.vue';
import AppCard from '@/counter/tailwind/components/AppCard.vue';
import TabNav from '@/counter/tailwind/components/TabNav.vue';
import SearchInput from '@/counter/tailwind/components/SearchInput.vue';
import PayButton from '@/counter/tailwind/components/PayButton.vue';
import Badge from '@/counter/tailwind/components/Badge.vue';
import InlineAlert from '@/counter/tailwind/components/InlineAlert.vue';
import CounterPaginator from '@/counter/tailwind/components/CounterPaginator.vue';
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
            <nav aria-label="Ruta" class="tw:mb-2 tw:flex tw:items-center tw:gap-1 tw:text-sm tw:text-slate-500">
                <Link :href="homeIndex()" class="tw:hover:text-slate-800">Inicio</Link>
                <span>/</span>
                <Link :href="propertyTaxIndex()" class="tw:hover:text-slate-800">Impuesto Predial</Link>
                <span>/</span>
                <span class="tw:text-slate-700">Detalle</span>
            </nav>

            <div class="tw:mb-6">
                <div class="ct-kicker">Detalle del predio</div>
                <h1 class="ct-heading tw:mt-1">{{ property.registration_number ?? 'Sin matrícula' }}</h1>
                <div class="tw:mt-2 tw:flex tw:flex-wrap tw:gap-4 tw:text-sm tw:text-slate-500">
                    <span><i class="bi bi-card-text tw:mr-1"></i>Cédula catastral: <span class="tw:text-slate-900">{{ property.cadastral_code }}</span></span>
                    <span v-if="property.latest_record?.address"><i class="bi bi-geo-alt tw:mr-1"></i>{{ property.latest_record.address }}</span>
                </div>
            </div>

            <TabNav :tabs="infoTabs" v-model="infoTab" />

            <section v-if="infoTab === 'general'" class="tw:mb-4 tw:grid tw:grid-cols-1 tw:gap-4 tw:lg:grid-cols-12">
                <div class="tw:lg:col-span-7">
                    <AppCard v-if="property.latest_record" title="Información vigente" icon="house-door" class="tw:h-full">
                        <dl class="tw:grid tw:grid-cols-1 tw:gap-4 tw:md:grid-cols-4">
                            <div class="tw:md:col-span-2">
                                <dt class="tw:text-xs tw:text-slate-500">Cédula catastral</dt>
                                <dd class="tw:font-medium">{{ property.cadastral_code }}</dd>
                            </div>
                            <div class="tw:md:col-span-2">
                                <dt class="tw:text-xs tw:text-slate-500">Avalúo catastral</dt>
                                <dd class="tw:font-semibold">{{ formatCurrency(property.latest_record.appraisal_value) }}</dd>
                            </div>
                            <div class="tw:md:col-span-4">
                                <dt class="tw:text-xs tw:text-slate-500">Dirección</dt>
                                <dd class="tw:font-medium">{{ property.latest_record.address }}</dd>
                            </div>
                            <div class="tw:md:col-span-2">
                                <dt class="tw:text-xs tw:text-slate-500">Tipo de predio</dt>
                                <dd class="tw:font-medium">{{ property.latest_record.property_type?.name ?? '—' }}</dd>
                            </div>
                            <div class="tw:md:col-span-2">
                                <dt class="tw:text-xs tw:text-slate-500">Destino económico</dt>
                                <dd class="tw:font-medium">{{ formatRecordEconomicDestination(property.latest_record) }}</dd>
                            </div>
                            <div>
                                <dt class="tw:text-xs tw:text-slate-500">Área terreno</dt>
                                <dd class="tw:font-medium">{{ formatRecordArea(property.latest_record) }}</dd>
                            </div>
                            <div>
                                <dt class="tw:text-xs tw:text-slate-500">Área construida</dt>
                                <dd class="tw:font-medium">{{ property.latest_record.built_area
                                    ? `${formatFloat(property.latest_record.built_area)} m²`
                                    : '—'
                                }}</dd>
                            </div>
                        </dl>
                    </AppCard>
                    <InlineAlert v-else variant="secondary" message="No hay información vigente disponible para este predio." />
                </div>

                <div class="tw:lg:col-span-5">
                    <AppCard title="Propietario principal" icon="person-vcard" class="tw:h-full">
                        <dl v-if="property.latest_main_owner" class="tw:grid tw:grid-cols-1 tw:gap-4 tw:md:grid-cols-3">
                            <div class="tw:md:col-span-3">
                                <dt class="tw:text-xs tw:text-slate-500">Nombre</dt>
                                <dd class="tw:font-medium">{{ property.latest_main_owner.name }}</dd>
                            </div>
                            <div class="tw:md:col-span-2">
                                <dt class="tw:text-xs tw:text-slate-500">Documento</dt>
                                <dd class="tw:font-medium">
                                    {{ property.latest_main_owner.identification_type }}
                                    {{ property.latest_main_owner.identification_number }}
                                </dd>
                            </div>
                            <div>
                                <dt class="tw:text-xs tw:text-slate-500">Orden</dt>
                                <dd class="tw:font-medium">{{ property.latest_main_owner.order }}</dd>
                            </div>
                        </dl>
                        <p v-else class="tw:text-sm tw:text-slate-500">
                            No hay propietario principal registrado.
                        </p>
                    </AppCard>
                </div>
            </section>

            <section v-if="infoTab === 'records'" class="tw:mb-4">
                <AppCard title="Histórico de avalúos" icon="clock-history">
                    <div class="tw:mb-4 tw:max-w-xs">
                        <SearchInput id="filter-record-year" label="Vigencia" v-model="filters.record_year" />
                    </div>

                    <div class="ct-table-wrapper">
                        <table class="ct-table">
                            <thead>
                                <tr>
                                    <th>Vigencia</th>
                                    <th>Dirección</th>
                                    <th class="tw:text-right">Avalúo</th>
                                    <th>Tipo</th>
                                    <th>Destino</th>
                                    <th>Área terreno</th>
                                    <th>Área construida</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="record in records.data" :key="record.id" class="tw:hover:bg-slate-50">
                                    <td>{{ record.fiscal_year }}</td>
                                    <td>{{ record.address }}</td>
                                    <td class="tw:text-right tw:font-medium">{{ formatCurrency(record.appraisal_value) }}</td>
                                    <td>{{ record.property_type?.name }}</td>
                                    <td>{{ formatRecordEconomicDestination(record) }}</td>
                                    <td>{{ formatRecordArea(record) }}</td>
                                    <td>{{ `${formatFloat(record.built_area)} m²` }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <CounterPaginator :paginator="records" class="tw:mt-4" />
                </AppCard>
            </section>

            <div class="tw:mt-8 tw:mb-4">
                <h2 class="tw:text-lg tw:font-bold tw:text-slate-900">Liquidación</h2>
                <p class="ct-lead tw:mt-1">Selecciona las vigencias que deseas pagar.</p>
            </div>

            <TabNav :tabs="taxTabs" v-model="taxTab" />

            <section v-if="taxTab === 'general'">
                <div class="ct-card-soft tw:mb-4">
                    <div v-if="paymentServices.length > 0" class="tw:flex tw:flex-wrap tw:items-center tw:gap-2">
                        <PayButton
                            v-for="service in paymentServices"
                            :key="service.type"
                            :label="serviceLabel[service.type] ?? 'Pagar'"
                            :pending="paymentPending()"
                            :disabled="selectedYears.length === 0"
                            @click="pay(service.type)"
                        />
                        <span v-if="selectedYears.length === 0 && !paymentPending()" class="tw:text-sm tw:text-slate-500">
                            <i class="bi bi-info-circle tw:mr-1"></i>
                            Marca las vigencias que deseas pagar y luego haz clic en el botón.
                        </span>
                    </div>
                    <p v-else class="tw:text-sm tw:text-slate-500">
                        <i class="bi bi-lock tw:mr-1"></i>
                        No hay servicio de pago en línea configurado. Comuníquese con la oficina de tesorería.
                    </p>
                    <InlineAlert v-if="paymentError" variant="danger" class="tw:mt-3 tw:mb-0">
                        <span class="tw:font-semibold">Error:</span> {{ paymentError }}
                    </InlineAlert>
                </div>

                <div :class="['ct-card-soft tw:mb-4 tw:grid tw:grid-cols-2 tw:gap-4', preview?.administrative_charge ? 'tw:md:grid-cols-6' : 'tw:md:grid-cols-5']">
                    <div>
                        <div class="tw:text-sm tw:text-slate-500">Vigencias seleccionadas</div>
                        <div class="tw:text-xl tw:font-semibold">{{ selectedYears.length || '—' }}</div>
                    </div>
                    <div>
                        <div class="tw:text-sm tw:text-slate-500">Intereses</div>
                        <div class="tw:text-xl tw:font-semibold">{{ formatSelectedTotal(preview?.total_interest) }}</div>
                    </div>
                    <div>
                        <div class="tw:text-sm tw:text-slate-500">Desc. interés</div>
                        <div class="tw:text-xl tw:font-semibold">{{ formatSelectedTotal(preview?.total_interest_discount) }}</div>
                    </div>
                    <div>
                        <div class="tw:text-sm tw:text-slate-500">Desc. incentivo</div>
                        <div class="tw:text-xl tw:font-semibold">{{ formatSelectedTotal(preview?.total_incentive_discount) }}</div>
                    </div>
                    <div v-if="preview?.administrative_charge">
                        <div class="tw:text-sm tw:text-slate-500">Cargo administrativo</div>
                        <div class="tw:text-xl tw:font-semibold">{{ formatSelectedTotal(preview.administrative_charge) }}</div>
                    </div>
                    <div>
                        <div class="tw:text-sm tw:text-slate-500">Total a pagar</div>
                        <div class="tw:text-xl tw:font-bold tw:text-emerald-700">{{ formatSelectedTotal(preview?.total) }}</div>
                    </div>
                </div>

                <div class="ct-table-wrapper">
                    <table class="ct-table">
                        <thead>
                            <tr>
                                <th title="Selecciona las vigencias que deseas incluir en tu pago" class="tw:w-10">
                                    <input
                                        type="checkbox"
                                        class="ct-checkbox"
                                        aria-label="Seleccionar todas las vigencias"
                                        :disabled="paymentPending()"
                                        :checked="allSelected"
                                        @change="toggleAll"
                                    >
                                </th>
                                <th>Vigencia</th>
                                <th>Tipo de tasa</th>
                                <th class="tw:text-right">Avalúo / Valor</th>
                                <th class="tw:text-right">Interés mora</th>
                                <th class="tw:text-right">Desc. interés</th>
                                <th class="tw:text-right">Desc. incentivo</th>
                                <th class="tw:text-right">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <template v-for="assessment in assessments" :key="assessment.id">
                                <tr>
                                    <td>
                                        <input
                                            type="checkbox"
                                            class="ct-checkbox"
                                            :aria-label="`Vigencia ${assessment.fiscal_year}`"
                                            :disabled="paymentPending()"
                                            :checked="selectedYears.includes(assessment.fiscal_year)"
                                            @change="toggleYear(assessment.fiscal_year)"
                                        >
                                    </td>
                                    <td>
                                        <div class="tw:font-semibold">{{ assessment.fiscal_year }}</div>
                                        <div class="tw:text-xs tw:text-slate-500">
                                            {{ assessment.details?.length ?? 0 }} tasa{{ (assessment.details?.length ?? 0) !== 1 ? 's' : '' }}
                                        </div>
                                    </td>
                                    <td class="tw:text-sm tw:text-slate-500 tw:italic">Resumen anual</td>
                                    <td class="tw:text-right">{{ formatCurrency(assessment.record?.appraisal_value) }}</td>
                                    <td class="tw:text-right">{{ formatCurrency(preview?.rows[assessment.fiscal_year]?.total_interest) }}</td>
                                    <td class="tw:text-right">{{ formatCurrency(preview?.rows[assessment.fiscal_year]?.total_interest_discount) }}</td>
                                    <td class="tw:text-right">{{ formatCurrency(preview?.rows[assessment.fiscal_year]?.total_incentive_discount) }}</td>
                                    <td class="tw:text-right tw:font-semibold tw:text-emerald-700">{{ formatCurrency(preview?.rows[assessment.fiscal_year]?.total) }}</td>
                                </tr>

                                <tr
                                    v-for="detail in assessment.details"
                                    :key="detail.id"
                                    class="tw:text-sm tw:text-slate-500"
                                >
                                    <td></td>
                                    <td class="tw:pl-6">
                                        <i class="bi bi-arrow-return-right tw:opacity-50"></i>
                                    </td>
                                    <td>
                                        <div class="tw:font-medium">{{ formatRateType(detail.type) }}</div>
                                        <div class="tw:opacity-75">
                                            {{ formatRateValueWithDivisor(detail) }}
                                            <i
                                                class="bi bi-info-circle tw:cursor-help tw:text-[0.7rem] tw:opacity-75"
                                                @mouseenter="(e) => showRatePopover(e as MouseEvent, detail)"
                                                @mouseleave="hideInfo"
                                            ></i>
                                        </div>
                                    </td>
                                    <td class="tw:text-right">
                                        <div v-if="detail.gross_value !== null">
                                            <span class="tw:opacity-75">Bruto:</span> {{ formatCurrency(detail.gross_value) }}
                                            <i
                                                v-if="detail.applied_caps?.length || detail.min_value_applied"
                                                class="bi bi-info-circle tw:cursor-help tw:text-[0.7rem] tw:opacity-75"
                                                @mouseenter="(e) => showCapPopover(e as MouseEvent, detail)"
                                                @mouseleave="hideInfo"
                                            ></i>
                                        </div>
                                        <div v-if="detail.net_value !== null">
                                            <span class="tw:opacity-75">Neto:</span> {{ formatCurrency(detail.net_value) }}
                                            <i
                                                v-if="detail.applied_caps?.length || detail.min_value_applied"
                                                class="bi bi-info-circle tw:cursor-help tw:text-[0.7rem] tw:opacity-75"
                                                @mouseenter="(e) => showCapPopover(e as MouseEvent, detail)"
                                                @mouseleave="hideInfo"
                                            ></i>
                                        </div>
                                    </td>
                                    <td class="tw:text-right">{{ formatCurrency(detail.interest) }}</td>
                                    <td class="tw:text-right">{{ formatCurrency(detail.interest_discount) }}</td>
                                    <td class="tw:text-right">{{ formatCurrency(detail.incentive_discount) }}</td>
                                    <td class="tw:text-right tw:font-medium">{{ formatCurrency(detail.total) }}</td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </section>

            <section v-if="taxTab === 'history'">
                <div v-if="combinedDocuments.length === 0" class="ct-card tw:py-12 tw:text-center">
                    <i class="bi bi-receipt tw:mb-2 tw:block tw:text-3xl tw:text-slate-300"></i>
                    <p class="tw:text-sm tw:text-slate-500">No hay liquidaciones generadas todavía.</p>
                </div>

                <div v-else class="ct-table-wrapper">
                    <table class="ct-table">
                        <thead>
                            <tr>
                                <th>Tipo</th>
                                <th>Consecutivo</th>
                                <th>Vigencias</th>
                                <th>Fecha</th>
                                <th class="tw:text-right">Valor</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="doc in combinedDocuments" :key="doc.id" class="tw:hover:bg-slate-50">
                                <td>
                                    <Badge
                                        :label="documentBadges[doc.type].label"
                                        :variant="documentBadges[doc.type].variant"
                                    />
                                </td>
                                <td class="tw:font-medium">{{ doc.consecutive }}</td>
                                <td>{{ doc.years.length ? doc.years.join(', ') : '—' }}</td>
                                <td class="tw:text-slate-500">{{ formatDate(doc.date) }}</td>
                                <td class="tw:text-right tw:font-medium">
                                    {{ doc.amount !== undefined ? formatCurrency(doc.amount) : '—' }}
                                </td>
                                <td class="tw:text-right">
                                    <a
                                        :href="doc.downloadUrl"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="ct-btn ct-btn-neutral ct-btn-sm"
                                    >
                                        <i class="bi bi-file-earmark-pdf"></i>PDF
                                    </a>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </PageContainer>
    </Layout>

    <Teleport to="body">
        <div
            v-if="hoveredInfo"
            class="tw:pointer-events-none tw:fixed tw:z-[9999] tw:max-w-[260px] tw:rounded-lg tw:border tw:border-slate-200 tw:bg-white tw:p-2 tw:text-xs tw:shadow-lg"
            :style="{ top: infoPopoverPos.y + 'px', left: infoPopoverPos.x + 'px' }"
        >
            <div class="tw:mb-1 tw:font-semibold">{{ hoveredInfo.title }}</div>
            <div v-for="(line, index) in hoveredInfo.lines" :key="index" class="tw:mb-1 tw:text-slate-500">
                {{ line }}
            </div>
        </div>
    </Teleport>
</template>
