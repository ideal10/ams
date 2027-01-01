<script setup lang="ts">
import ActionBarLink from '@/shared/components/ActionBarLink.vue';
import { usePermissions } from '@/office/composables/usePermissions';
import { Link, router } from '@inertiajs/vue3';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import { UiButton, UiDetails, UiEmpty, UiPanel, UiTable, type UiColumn } from '@ideal10/stylebook';
import ConfirmAction from '@/office/components/actions/ConfirmAction.vue';
import StatusBadge from '@/office/components/status/StatusBadge.vue';
import { annul, download, downloadInstallment } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/AgreementController';
import { create as createPayment, reverse } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/AgreementPaymentController';
import { retry, show as showPosting } from '@/actions/App/Office/Http/Controllers/Treasury/FinancieroPostingController';
import { formatDate } from '@/office/formatting';
import { formatCurrency } from '@/shared/formatting/numbers';
import type { Property } from '@/office/types/treasury/Property';
import type { PropertyTaxAgreement } from '@/office/types/treasury/PropertyTaxAgreement';
import type { AgreementProgressRow, PostingSummary } from '@/office/types/treasury/FinancieroPosting';
import agreementsRoutes from '@/routes/office/treasury/agreements';
import propertyAgreementsRoutes from '@/routes/office/treasury/properties/agreements';

const { property, agreement, progress, postings } = defineProps<{
    property: Property;
    agreement: PropertyTaxAgreement;
    progress: AgreementProgressRow[] | null;
    /** Each abono's latest Financiero posting, keyed by abono id. */
    postings: Record<string, PostingSummary>;
}>();

const { can } = usePermissions();

function postingOf(payment: { id?: string }): PostingSummary | undefined {
    return payment.id === undefined ? undefined : postings[payment.id];
}

const details = [
    { label: 'Consecutivo', value: agreement.consecutive },
    { label: 'Vigencias', value: agreement.years?.join(', ') },
    { label: 'Valor total', value: formatCurrency(agreement.total_amount) },
    { label: 'Fecha del acuerdo', value: formatDate(agreement.agreed_at) },
    { label: 'Estado', key: 'status' },
];

const installmentColumns: UiColumn[] = [
    { key: 'number', label: '#' },
    { key: 'due_date', label: 'Fecha de vencimiento', format: (value: string | null) => formatDate(value) },
    { key: 'amount', label: 'Valor', format: (value: number) => formatCurrency(value), align: 'right' },
    { key: 'status', label: 'Estado' },
    { key: 'actions', label: '' },
];

const progressColumns: UiColumn[] = [
    { key: 'fiscal_year', label: 'Vigencia', format: (value: number | null) => String(value ?? '—') },
    { key: 'concept', label: 'Concepto' },
    { key: 'charged', label: 'Valor acordado', format: (value: number) => formatCurrency(value), align: 'right' },
    { key: 'paid', label: 'Abonado', format: (value: number) => formatCurrency(value), align: 'right' },
    { key: 'outstanding', label: 'Saldo', format: (value: number) => formatCurrency(value), align: 'right' },
];

const paymentColumns: UiColumn[] = [
    { key: 'consecutive', label: '#' },
    { key: 'amount', label: 'Valor', format: (value: number) => formatCurrency(value), align: 'right' },
    { key: 'installments', label: 'Cuotas cubiertas' },
    { key: 'posting', label: 'Contabilidad' },
    { key: 'created_at', label: 'Fecha', format: (value: string | null) => formatDate(value) },
    { key: 'status', label: 'Estado' },
    { key: 'actions', label: '' },
];

function retryPosting(id: string) {
    router.post(retry(id).url, {}, { preserveScroll: true });
}
</script>

<template>
    <Layout title="Acuerdo de Pago">
        <template #actions>
            <ActionButtons create-route="office.treasury.properties.agreements.create" :create-href="propertyAgreementsRoutes.create(property.id!).url" :back-href="propertyAgreementsRoutes.index(property.id!).url" :search-href="agreementsRoutes.index().url">
                <ActionBarLink external :href="download({ property, agreement }).url" label="Descargar PDF" icon="pdf"></ActionBarLink>
                <ActionBarLink
                    v-if="!agreement.annulled_at && !agreement.paid_at && can('treasury.agreements.register_payment')"
                    :href="createPayment({ property, agreement }).url"
                    label="Registrar Abono"
                    icon="money"
                ></ActionBarLink>
                <ConfirmAction bar icon="ban"
                    permission="treasury.agreements.annul"
                    v-if="!agreement.annulled_at"
                    label="Anular"
                    variant="danger"
                    message="¿Confirmar anulación del acuerdo de pago?"
                    @confirm="router.post(annul({ property, agreement }).url)"
                ></ConfirmAction>
            </ActionButtons>
        </template>

        <UiPanel title="Datos del Acuerdo">
            <UiDetails :items="details">
                <template #status>
                    <StatusBadge
                        :label="agreement.annulled_at ? 'Anulado' : (agreement.paid_at ? 'Pagado' : 'Vigente')"
                        :variant="agreement.annulled_at ? 'secondary' : (agreement.paid_at ? 'primary' : 'success')"
                    ></StatusBadge>
                </template>
            </UiDetails>
        </UiPanel>

        <UiPanel title="Cuotas" flush>
            <UiTable :columns="installmentColumns" :rows="agreement.installments ?? []" bare>
                <template #cell-status="{ row }">
                    <StatusBadge
                        :label="row.paid_at ? 'Pagada' : 'Pendiente'"
                        :variant="row.paid_at ? 'success' : 'secondary'"
                    ></StatusBadge>
                </template>
                <template #cell-actions="{ row }">
                    <UiButton
                        v-if="!row.paid_at && !agreement.annulled_at && can('treasury.agreements.download')"
                        as="a"
                        size="sm"
                        label="Descargar cuota"
                        :href="downloadInstallment({ property, agreement, installment: row }).url"
                    ></UiButton>
                </template>
            </UiTable>
        </UiPanel>

        <UiPanel v-if="progress !== null" title="Progreso por vigencia y concepto" flush>
            <UiTable
                v-if="progress.length"
                :columns="progressColumns"
                :rows="progress"
                :row-key="(row: AgreementProgressRow) => `${row.fiscal_year}-${row.concept}`"
                bare
            ></UiTable>
            <UiEmpty v-else title="Sin movimientos" text="El acuerdo aún no tiene movimientos en el registro de tesorería."></UiEmpty>
        </UiPanel>

        <UiPanel title="Abonos" flush>
            <UiTable v-if="agreement.payments?.length" :columns="paymentColumns" :rows="agreement.payments" bare>
                <template #cell-installments="{ row }">
                    {{ row.installments?.map((i: { number?: number }) => i.number).join(', ') }}
                </template>
                <template #cell-posting="{ row }">
                    <div class="flex items-center gap-1">
                        <template v-if="postingOf(row)">
                            <Link
                                v-if="can('treasury.financiero_postings.view')"
                                :href="showPosting(postingOf(row)!.id).url"
                            >
                                <StatusBadge :label="postingOf(row)!.status_label" :variant="postingOf(row)!.status_variant"></StatusBadge>
                            </Link>
                            <StatusBadge
                                v-else
                                :label="postingOf(row)!.status_label"
                                :variant="postingOf(row)!.status_variant"
                            ></StatusBadge>
                            <span v-if="postingOf(row)!.voucher_number">No. {{ postingOf(row)!.voucher_number }}</span>
                            <ConfirmAction
                                v-if="postingOf(row)!.retryable"
                                permission="treasury.financiero_postings.retry"
                                label="Reintentar"
                                variant="primary"
                                message="¿Enviar de nuevo este abono a Financiero? Financiero no lo registra dos veces."
                                @confirm="retryPosting(postingOf(row)!.id)"
                            ></ConfirmAction>
                        </template>
                        <StatusBadge
                            v-else-if="!row.reversed_at"
                            :label="row.financiero_synced_at ? 'Contabilizado' : (row.financiero_sync_error ? 'Error' : 'Pendiente')"
                            :variant="row.financiero_synced_at ? 'success' : (row.financiero_sync_error ? 'danger' : 'secondary')"
                        ></StatusBadge>
                    </div>
                </template>
                <template #cell-status="{ row }">
                    <StatusBadge
                        :label="row.reversed_at ? 'Reversado' : 'Activo'"
                        :variant="row.reversed_at ? 'secondary' : 'success'"
                    ></StatusBadge>
                </template>
                <template #cell-actions="{ row }">
                    <ConfirmAction
                        v-if="!row.reversed_at"
                        permission="treasury.agreements.reverse_payment"
                        label="Reversar"
                        variant="danger"
                        message="¿Confirmar reversión del abono?"
                        @confirm="router.post(reverse({ property, agreement, payment: row }).url)"
                    ></ConfirmAction>
                </template>
            </UiTable>
            <UiEmpty v-else title="Sin abonos" text="Sin abonos registrados."></UiEmpty>
        </UiPanel>
    </Layout>
</template>
