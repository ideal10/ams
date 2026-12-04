<script setup lang="ts">
import { ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { UiAlert, UiButton, UiDetails, UiEmpty, UiInput, UiModal, UiPanel, UiTable, UiTextarea, type UiColumn } from '@ideal10/stylebook';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionBarButton from '@/shared/components/ActionBarButton.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ConfirmAction from '@/office/components/actions/ConfirmAction.vue';
import StatusBadge from '@/office/components/status/StatusBadge.vue';
import { usePermissions } from '@/office/composables/usePermissions';
import { index, resolve, retry } from '@/actions/App/Office/Http/Controllers/Treasury/FinancieroPostingController';
import { show as showAccount } from '@/actions/App/Office/Http/Controllers/Treasury/TaxpayerAccountController';
import { formatDatetime } from '@/office/formatting';
import { formatCurrency } from '@/shared/formatting/numbers';
import type { FinancieroPostingDetail } from '@/office/types/treasury/FinancieroPosting';

const { posting } = defineProps<{
    posting: FinancieroPostingDetail;
}>();

const { can } = usePermissions();

const resolving = ref(false);
const processing = ref(false);
const resolution = ref({ financiero_reference: '', note: '' });

function submitRetry() {
    processing.value = true;
    router.post(retry(posting.id).url, {}, { preserveScroll: true, onFinish: () => (processing.value = false) });
}

function submitResolve() {
    processing.value = true;
    router.post(resolve(posting.id).url, resolution.value, {
        preserveScroll: true,
        onSuccess: () => (resolving.value = false),
        onFinish: () => (processing.value = false),
    });
}

const details = [
    { label: 'Documento', value: `${posting.source_label} — ${posting.document}` },
    { label: 'Operación', value: posting.operation_label },
    { label: 'Estado', key: 'status' },
    { label: 'Registrada', value: formatDatetime(posting.created_at) },
    { label: 'Contabilizada', value: posting.posted_at ? formatDatetime(posting.posted_at) : '—' },
    { label: 'Intentos', value: posting.attempts },
    { label: 'Referencia en Financiero', key: 'reference' },
    ...(posting.resolved_by
        ? [{ label: 'Registrada a mano por', value: posting.resolved_by + (posting.resolution_note ? ` — ${posting.resolution_note}` : '') }]
        : []),
    { label: 'Clave', value: posting.idempotency_key },
];

const lineColumns: UiColumn[] = [
    { key: 'fiscal_year', label: 'Vigencia', format: (value: number | null) => String(value ?? '—') },
    { key: 'concept', label: 'Concepto' },
    { key: 'amount', label: 'Valor', align: 'right', format: (value: number | string) => formatCurrency(Number(value)) },
];

const attemptColumns: UiColumn[] = [
    { key: 'started_at', label: 'Inicio', format: (value: string) => formatDatetime(value) },
    { key: 'finished_at', label: 'Fin', format: (value: string | null) => (value ? formatDatetime(value) : '—') },
    { key: 'outcome', label: 'Resultado', format: (value: string | null) => value ?? 'En curso' },
    { key: 'triggered_by', label: 'Solicitado por', format: (value: string | null) => value ?? 'Automático' },
    { key: 'detail', label: 'Detalle' },
];
</script>

<template>
    <Layout title="Contabilización en Financiero">
        <template #actions>
            <ActionButtons :search-href="index().url">
                <ConfirmAction bar icon="refresh"
                    v-if="posting.retryable"
                    permission="treasury.financiero_postings.retry"
                    label="Reintentar"
                    variant="primary"
                    :disabled="processing"
                    message="¿Enviar de nuevo a Financiero? Financiero no la registra dos veces."
                    @confirm="submitRetry"
                ></ConfirmAction>
                <ActionBarButton
                    v-if="posting.resolvable && can('treasury.financiero_postings.resolve')"
                    label="Marcar como registrada"
                    icon="check"
                    @click="resolving = true"
                ></ActionBarButton>
            </ActionButtons>
        </template>

        <div class="grid gap-gap md:grid-cols-2">
            <UiPanel title="Contabilización">
                <div class="flex flex-col gap-2">
                    <UiDetails :items="details">
                        <template #status><StatusBadge :label="posting.status_label" :variant="posting.status_variant"></StatusBadge></template>
                        <template #reference>
                            <code v-if="posting.financiero_reference">{{ JSON.stringify(posting.financiero_reference) }}</code>
                            <template v-else>—</template>
                        </template>
                    </UiDetails>
                    <UiAlert v-if="posting.last_error" tone="danger" :message="posting.last_error"></UiAlert>
                </div>
            </UiPanel>

            <UiPanel title="Movimiento en el registro de tesorería" :flush="!!posting.transaction">
                <template v-if="posting.transaction">
                    <p class="px-2 py-1 text-note">
                        {{ posting.transaction.kind }} Nro. {{ posting.transaction.consecutive }} —
                        <Link v-if="can('treasury.taxpayer_accounts.view')" :href="showAccount(posting.transaction.account_id).url">{{ posting.transaction.taxpayer }}</Link>
                        <template v-else>{{ posting.transaction.taxpayer }}</template>
                    </p>
                    <UiTable bare :columns="lineColumns" :rows="posting.transaction.lines" :row-key="(line: any) => `${line.concept}-${line.fiscal_year}-${line.amount}`"></UiTable>
                </template>
                <UiEmpty v-else title="Sin movimiento asociado."></UiEmpty>
            </UiPanel>
        </div>

        <UiPanel title="Intentos" flush>
            <UiTable v-if="posting.attempt_log.length" bare :columns="attemptColumns" :rows="posting.attempt_log">
                <template #cell-detail="{ row }">
                    <template v-if="row.error">{{ row.error }}</template>
                    <code v-else-if="row.response" class="break-all">{{ JSON.stringify(row.response) }}</code>
                    <template v-else>—</template>
                </template>
            </UiTable>
            <UiEmpty v-else title="Sin intentos."></UiEmpty>
        </UiPanel>

        <UiModal v-model="resolving" title="Marcar como registrada en Financiero">
            <div class="flex flex-col gap-2">
                <UiInput id="resolution-reference" v-model="resolution.financiero_reference" label="Comprobante o recibo en Financiero" maxlength="100"></UiInput>
                <UiTextarea id="resolution-note" v-model="resolution.note" label="Observación" :rows="3" maxlength="1000"></UiTextarea>
            </div>

            <template #footer>
                <UiButton label="Cancelar" @click="resolving = false"></UiButton>
                <UiButton variant="primary" label="Marcar como registrada" :disabled="processing" @click="submitResolve"></UiButton>
            </template>
        </UiModal>
    </Layout>
</template>
