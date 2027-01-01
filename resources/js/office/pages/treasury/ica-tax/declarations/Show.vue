<script setup lang="ts">
import { ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import Layout from '@/office/layouts/PropertyTax.vue';
import { UiAlert, UiButton, UiInput, UiPanel, UiTable, type UiColumn } from '@ideal10/stylebook';
import ActionBarLink from '@/shared/components/ActionBarLink.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ConfirmAction from '@/office/components/actions/ConfirmAction.vue';
import { usePermissions } from '@/office/composables/usePermissions';
import { annul, correct, download, edit, file, index, show } from '@/actions/App/Office/Http/Controllers/Treasury/IcaTax/IcaDeclarationController';
import { download as downloadSlip, registerPayment, store as issueSlip, undoPayment } from '@/actions/App/Office/Http/Controllers/Treasury/IcaTax/IcaPaymentSlipController';
import { today } from '@/shared/formatting/dates';
import { formatCurrency as formatNumericCurrency } from '@/shared/formatting/numbers';

/** Amounts arrive as decimal strings from the server. */
const formatCurrency = (value: string | number | null | undefined): string => formatNumericCurrency(value as Intl.StringNumericLiteral);
import type { IcaDeclarationRow, IcaPaymentSlipRow } from '@/office/types/treasury/IcaTax';

interface DeclarationDetail extends IcaDeclarationRow {
    activity_type: string;
    calculation_mode: string;
    interest_mode: string;
    installments: number;
    due_on: string | null;
    filed_at: string | null;
    filed_by: string | null;
    voided_at: string | null;
    void_reason: string | null;
    is_draft: boolean;
    is_in_force: boolean;
    replaces: { id: string; number: number | null } | null;
    replacement: { id: string; version: number } | null;
    lines: { line: number; label: string; calculated_amount: string; amount: string; is_override: boolean; override_reason: string | null }[];
    sanctions: { kind: string; amount: string }[];
    payment_slips: IcaPaymentSlipRow[];
    withholdings: { identification: string; name: string; base: string | null; rate_per_mil: string | null; amount: string }[];
    edited_prefills: { line: number; label: string; found: string; declared: string }[];
}

const props = defineProps<{
    declaration: DeclarationDetail;
    /** What the return still owes in the ledger; null when it is not in force. */
    outstanding: string | null;
}>();

const { can } = usePermissions();

const voidForm = useForm({ reason: '' });
const slipForm = useForm({ expires_on: today(15) });
const paymentForm = useForm({ amount: '', paid_on: today(), reference: '' });
const payingSlip = ref<IcaPaymentSlipRow | null>(null);

function startPayment(slip: IcaPaymentSlipRow): void {
    payingSlip.value = slip;
    paymentForm.amount = slip.total;
}

const withholdingColumns: UiColumn[] = [
    { key: 'name', label: 'Retenido' },
    { key: 'base', label: 'Base', align: 'right' },
    { key: 'rate_per_mil', label: 'Tarifa (‰)', align: 'right' },
    { key: 'amount', label: 'Valor retenido', align: 'right' },
];

const lineColumns: UiColumn[] = [
    { key: 'label', label: 'Renglón' },
    { key: 'amount', label: 'Valor', align: 'right', format: (value: string) => formatCurrency(value) },
    { key: 'adjustment', label: 'Ajuste' },
];

const slipColumns: UiColumn[] = [
    { key: 'number', label: 'Número' },
    { key: 'installment', label: 'Cuota', format: (value: number | null) => String(value ?? '—') },
    { key: 'status', label: 'Estado' },
    { key: 'capital', label: 'Capital', align: 'right', format: (value: string) => formatCurrency(value) },
    { key: 'interest', label: 'Intereses', align: 'right', format: (value: string) => formatCurrency(value) },
    { key: 'total', label: 'Total', align: 'right', format: (value: string) => formatCurrency(value) },
    { key: 'expires_on', label: 'Vence' },
    { key: 'actions', label: '' },
];
</script>

<template>
    <Layout :title="`Declaración ${declaration.number ?? '(borrador)'} — versión ${declaration.version}`">
        <template #actions>
            <ActionButtons :back-href="index().url">
                <ActionBarLink v-if="declaration.is_draft && can('treasury.ica_declarations.create')" label="Editar borrador" icon="edit" :href="edit(declaration.id).url"></ActionBarLink>
                <ConfirmAction
                    v-if="declaration.is_draft"
                    bar
                    label="Presentar"
                    variant="primary"
                    permission="treasury.ica_declarations.file"
                    message="La declaración se numera, se causa en la cuenta del contribuyente y se contabiliza en Financiero. ¿Presentarla?"
                    @confirm="router.post(file.url(declaration.id))"
                ></ConfirmAction>
                <ConfirmAction
                    v-if="declaration.is_in_force"
                    bar
                    label="Corregir"
                    variant="warning"
                    permission="treasury.ica_declarations.create"
                    message="Se crea una nueva versión en borrador con los valores de esta. ¿Continuar?"
                    @confirm="router.post(correct.url(declaration.id))"
                ></ConfirmAction>
                <ActionBarLink v-if="!declaration.is_draft" label="PDF" icon="pdf" :href="download.url(declaration.id)" external></ActionBarLink>
            </ActionButtons>
        </template>

        <UiAlert v-if="declaration.replacement" tone="info">
            Esta versión fue reemplazada por la
            <Link :href="show(declaration.replacement.id).url" class="underline">versión {{ declaration.replacement.version }}</Link>.
        </UiAlert>
        <UiAlert v-if="declaration.voided_at" tone="danger">Anulada el {{ declaration.voided_at }}: {{ declaration.void_reason }}</UiAlert>

        <UiPanel>
            <dl class="grid grid-cols-[max-content_1fr] gap-x-6 gap-y-1 text-note">
                <dt class="text-muted">Contribuyente</dt>
                <dd>{{ declaration.taxpayer_identification }} — {{ declaration.taxpayer_name }}</dd>
                <dt class="text-muted">Formulario</dt>
                <dd>{{ declaration.form_type }}, año {{ declaration.fiscal_year }}<span v-if="declaration.period">, periodo {{ declaration.period }}</span></dd>
                <dt class="text-muted">Estado</dt>
                <dd>{{ declaration.status_label }}</dd>
                <dt class="text-muted">Actividad / cálculo</dt>
                <dd>{{ declaration.activity_type }} · {{ declaration.calculation_mode }} · intereses {{ declaration.interest_mode }}</dd>
                <dt class="text-muted">Vencimiento</dt>
                <dd>{{ declaration.due_on ?? '—' }}</dd>
                <dt class="text-muted">Presentada</dt>
                <dd>{{ declaration.filed_on ?? '—' }}<span v-if="declaration.filed_by"> por {{ declaration.filed_by }}</span></dd>
                <template v-if="outstanding !== null">
                    <dt class="text-muted">Saldo pendiente</dt>
                    <dd>{{ formatCurrency(outstanding) }}</dd>
                </template>
            </dl>
        </UiPanel>

        <UiAlert v-if="declaration.edited_prefills.length" tone="warning" title="Valores distintos a los que AMS encontró:">
            <ul class="list-disc pl-5">
                <li v-for="edited in declaration.edited_prefills" :key="edited.line">
                    Renglón {{ edited.line }} ({{ edited.label }}): declarado {{ formatCurrency(edited.declared) }}, AMS encontró {{ formatCurrency(edited.found) }}.
                </li>
            </ul>
        </UiAlert>

        <UiTable v-if="declaration.withholdings.length" :columns="withholdingColumns" :rows="declaration.withholdings.map((row, position) => ({ ...row, id: position }))">
            <template #cell-name="{ row }">{{ row.identification }} — {{ row.name }}</template>
            <template #cell-base="{ row }">{{ row.base === null ? '—' : formatCurrency(row.base) }}</template>
            <template #cell-rate_per_mil="{ row }">{{ row.rate_per_mil ?? '—' }}</template>
            <template #cell-amount="{ row }">{{ formatCurrency(row.amount) }}</template>
        </UiTable>

        <UiTable :columns="lineColumns" :rows="declaration.lines" row-key="line">
            <template #cell-label="{ row }"><span class="text-muted">{{ row.line }}.</span> {{ row.label }}</template>
            <template #cell-adjustment="{ row }">
                <span v-if="row.is_override" class="text-note text-muted">Calculado {{ formatCurrency(row.calculated_amount) }}: {{ row.override_reason }}</span>
            </template>
        </UiTable>

        <UiPanel v-if="declaration.is_in_force || declaration.payment_slips.length" title="Recibos de pago">
            <div class="flex flex-col gap-3">
                <form v-if="declaration.is_in_force && can('treasury.ica_payment_slips.create')" class="flex items-end gap-2" @submit.prevent="slipForm.post(issueSlip.url(declaration.id))">
                    <UiInput id="expires_on" v-model="slipForm.expires_on" type="date" label="Fecha límite de pago" :error="slipForm.errors.expires_on"></UiInput>
                    <UiButton type="submit" variant="primary" :disabled="slipForm.processing">Generar recibo</UiButton>
                </form>

                <UiTable :columns="slipColumns" :rows="declaration.payment_slips">
                    <template #cell-status="{ row }">{{ row.status_label }}<span v-if="row.paid_at"> ({{ row.paid_at }})</span></template>
                    <template #cell-actions="{ row }">
                        <span class="inline-flex items-center gap-1">
                            <UiButton v-if="row.number" as="a" size="sm" :href="downloadSlip.url(row.id)" target="_blank" rel="noopener">PDF</UiButton>
                            <UiButton v-if="row.status === 'open' && can('treasury.ica_payment_slips.register_payment')" size="sm" @click="startPayment(row)">Registrar pago</UiButton>
                            <ConfirmAction
                                v-if="row.can_undo_payment"
                                label="Deshacer pago"
                                permission="treasury.ica_payment_slips.register_payment"
                                :message="`El pago del recibo ${row.number} se reversa en la cuenta del contribuyente y su recibo de caja se anula en Financiero. ¿Deshacerlo?`"
                                @confirm="router.post(undoPayment.url(row.id))"
                            ></ConfirmAction>
                        </span>
                    </template>
                </UiTable>

                <form v-if="payingSlip" class="flex flex-wrap items-end gap-2" @submit.prevent="paymentForm.post(registerPayment.url(payingSlip.id), { onSuccess: () => (payingSlip = null) })">
                    <UiInput id="payment_amount" v-model="paymentForm.amount" type="number" step="0.01" :label="`Valor pagado (recibo ${payingSlip.number})`" :error="paymentForm.errors.amount"></UiInput>
                    <UiInput id="payment_paid_on" v-model="paymentForm.paid_on" type="date" label="Fecha de pago"></UiInput>
                    <UiInput id="payment_reference" v-model="paymentForm.reference" type="text" label="Referencia bancaria" :error="paymentForm.errors.reference"></UiInput>
                    <UiButton type="submit" variant="primary" :disabled="paymentForm.processing">Guardar pago</UiButton>
                    <UiButton variant="link" @click="payingSlip = null">Cancelar</UiButton>
                </form>
            </div>
        </UiPanel>

        <UiPanel v-if="declaration.is_in_force && can('treasury.ica_declarations.annul')" title="Anular la declaración">
            <form class="flex items-end gap-2" @submit.prevent="voidForm.post(annul.url(declaration.id))">
                <UiInput id="void_reason" v-model="voidForm.reason" type="text" placeholder="Motivo de la anulación" :error="voidForm.errors.reason" class="flex-1"></UiInput>
                <UiButton type="submit" variant="danger-outline" :disabled="voidForm.processing || props.declaration.payment_slips.some((slip) => slip.status === 'paid')">Anular</UiButton>
            </form>
        </UiPanel>
    </Layout>
</template>
