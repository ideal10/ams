<script setup lang="ts">
import ActionBarButton from '@/shared/components/ActionBarButton.vue';
import ActionBarLink from '@/shared/components/ActionBarLink.vue';
import { computed, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import ErrorAlert from '@/office/components/state/ErrorAlert.vue';
import { UiAlert, UiBadge, UiCheckbox, UiDetails, UiPanel, UiTable } from '@ideal10/stylebook';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ConfirmAction from '@/office/components/actions/ConfirmAction.vue';
import StatusBadge from '@/office/components/status/StatusBadge.vue';
import { usePermissions } from '@/office/composables/usePermissions';
import { annul, apply, destroy, downloadDocument, edit, validateDraft } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyMutationController';
import { index as activityLog } from '@/actions/App/Office/Http/Controllers/Audit/ActivityLogController';
import { formatCurrency, formatDatetime } from '@/office/formatting';
import {
    propertyMutationStatusVariants,
    type PropertyMutation,
    type PropertyMutationIssue,
    type PropertyMutationShowLine,
} from '@/office/types/treasury/PropertyMutation';
import propertyMutationsRoutes from '@/routes/office/treasury/property_mutations';

const page = usePage<{ errors: Record<string, string> }>();

const props = defineProps<{
    mutation: PropertyMutation;
    lines: PropertyMutationShowLine[];
    issues: PropertyMutationIssue[];
    annulBlockers: string[];
}>();

const { can } = usePermissions();

const isDraft = computed(() => props.mutation.status === 'draft');
const errors = computed(() => props.issues.filter((issue) => issue.severity === 'error'));
const warnings = computed(() => props.issues.filter((issue) => issue.severity === 'warning'));
const generalIssues = computed(() => props.issues.filter((issue) => issue.line_id === null));
const acknowledged = ref(false);

const canApply = computed(() => isDraft.value
    && props.mutation.validated_at !== null
    && errors.value.length === 0
    && (warnings.value.length === 0 || acknowledged.value));

const detailItems = computed(() => [
    { label: 'Estado', key: 'status' },
    { label: 'Documento soporte', value: props.mutation.document_filename ?? '—' },
    { label: 'Registrada', value: `${formatDatetime(props.mutation.created_at)} — ${props.mutation.creator?.name ?? '—'} (${props.mutation.ip ?? '—'})` },
    { label: 'Última validación', value: props.mutation.validated_at ? formatDatetime(props.mutation.validated_at) : 'Sin validar' },
    ...(props.mutation.applied_at ? [{ label: 'Aplicada', value: `${formatDatetime(props.mutation.applied_at)} — ${props.mutation.applier?.name ?? '—'}` }] : []),
    ...(props.mutation.annulled_at ? [{ label: 'Anulada', value: `${formatDatetime(props.mutation.annulled_at)} — ${props.mutation.annuller?.name ?? '—'}` }] : []),
    { label: 'Identificador', value: props.mutation.id },
]);

function lineIssues(line: PropertyMutationShowLine): PropertyMutationIssue[] {
    return props.issues.filter((issue) => issue.line_id === line.id);
}

/** Fields compared in the before/after table, with how to display them. */
const fields: { key: 'address' | 'appraisal_value' | 'hectares' | 'square_meters' | 'built_area' | 'stratum' | 'rate_per_mille' | 'economic_destination_code'; label: string; money?: boolean }[] = [
    { key: 'address', label: 'Dirección' },
    { key: 'appraisal_value', label: 'Avalúo', money: true },
    { key: 'hectares', label: 'Hectáreas' },
    { key: 'square_meters', label: 'Metros²' },
    { key: 'built_area', label: 'Área construida' },
    { key: 'stratum', label: 'Estrato' },
    { key: 'rate_per_mille', label: 'Tasa por mil (‰)' },
    { key: 'economic_destination_code', label: 'Destino (IGAC)' },
];

function display(value: unknown, money = false): string {
    if (value === null || value === undefined || value === '') {
        return '—';
    }

    return money ? formatCurrency(Number(value)) : String(value);
}

function changed(before: unknown, after: unknown): boolean {
    return before !== undefined && String(before ?? '') !== String(after ?? '') && Number(before) !== Number(after);
}

const effectColumns = [
    { key: 'action_label', label: 'Acción' },
    { key: 'subject', label: 'Sujeto' },
    { key: 'subject_id', label: 'Identificador' },
    { key: 'from_record_id', label: 'Origen' },
];

/** Rows of the before/after table of one line. */
function comparisonRows(line: PropertyMutationShowLine) {
    const isInscribe = line.operation === 'inscribe';
    const rows = fields.map((field) => ({
        label: field.label,
        before: display(line.before.record?.[field.key], field.money),
        after: display(line[field.key], field.money),
        isChanged: isInscribe && changed(line.before.record?.[field.key], line[field.key]),
    }));

    if (isInscribe) {
        rows.push({ label: 'Tipo / destino', before: '—', after: `${line.property_type?.name ?? '—'} / ${line.economic_destination?.name ?? '—'}`, isChanged: false });
    }

    rows.push({ label: 'Propietarios', before: ownersText(line.before.owners), after: isInscribe ? ownersText(line.owners) : '', isChanged: false });

    return rows;
}

function comparisonColumns(line: PropertyMutationShowLine) {
    if (line.operation === 'cancel') {
        return [
            { key: 'label', label: '' },
            { key: 'before', label: isDraft.value ? 'Se cancelará' : 'Cancelado' },
        ];
    }

    return [
        { key: 'label', label: '' },
        { key: 'before', label: isDraft.value ? 'Actual' : 'Anterior' },
        { key: 'after', label: isDraft.value ? 'Se inscribirá' : 'Inscrito' },
    ];
}

function ownersText(owners: { order: number; name: string; identification_number: string; is_main: boolean }[]): string {
    return owners.map((owner) => `${owner.order}. ${owner.name} (${owner.identification_number})${owner.is_main ? ' ★' : ''}`).join('\n') || '—';
}
</script>

<template>
    <Layout :title="`Mutación Predial #${mutation.consecutive}`">
        <ErrorAlert v-if="page.props.errors?.error" :key="page.props.errors.error" :message="page.props.errors.error"></ErrorAlert>
        <template #actions>
            <ActionButtons
                create-route="office.treasury.property_mutations.create" :create-href="propertyMutationsRoutes.create().url"
                :search-href="propertyMutationsRoutes.index().url"
                :edit-href="isDraft && can('treasury.property_mutations.create') ? edit(mutation).url : undefined"
            >
                <ActionBarLink external v-if="mutation.document_path && can('treasury.property_mutations.download')" :href="downloadDocument(mutation).url" label="Descargar Soporte" icon="attach"></ActionBarLink>
                <ActionBarLink :href="activityLog({ query: { property_mutation_id: mutation.id } }).url" label="Ver auditoría" icon="history"></ActionBarLink>
                <template v-if="isDraft && can('treasury.property_mutations.create')">
                    <ActionBarButton
                        label="Validar"
                        icon="check"
                        @click="router.post(validateDraft(mutation).url, {}, { preserveScroll: true })"
                    ></ActionBarButton>
                    <ConfirmAction bar icon="close"
                        label="Descartar"
                        message="El borrador se descartará sin cambiar ningún predio. ¿Confirmar?"
                        @confirm="router.delete(destroy(mutation).url)"
                    ></ConfirmAction>
                </template>
                <ConfirmAction bar icon="ban"
                    v-if="mutation.status === 'applied'"
                    permission="treasury.property_mutations.annul"
                    label="Anular"
                    :disabled="annulBlockers.length > 0"
                    message="Anular restaura los registros y propietarios cancelados y desactiva los inscritos. ¿Confirmar?"
                    @confirm="router.patch(annul(mutation).url)"
                ></ConfirmAction>
            </ActionButtons>
        </template>

        <div class="grid grid-cols-1 gap-gap md:grid-cols-2">
            <UiPanel title="Datos de la mutación">
                <UiDetails :items="detailItems">
                    <template #status>
                        <StatusBadge :label="mutation.status_label" :variant="propertyMutationStatusVariants[mutation.status]"></StatusBadge>
                    </template>
                </UiDetails>
            </UiPanel>

            <UiPanel v-if="isDraft" title="Validación y aplicación">
                <div class="flex flex-col gap-2">
                    <p v-if="!mutation.validated_at">Valide el borrador para ver sus errores y advertencias antes de aplicarlo.</p>
                    <p v-else class="flex gap-1">
                        <UiBadge tone="danger" :label="`${errors.length} error(es)`"></UiBadge>
                        <UiBadge tone="warning" :label="`${warnings.length} advertencia(s)`"></UiBadge>
                    </p>
                    <UiAlert v-for="issue in generalIssues" :key="issue.id" :tone="issue.severity === 'error' ? 'danger' : 'warning'">
                        {{ issue.message }}
                    </UiAlert>
                    <UiCheckbox
                        v-if="mutation.validated_at && errors.length === 0 && warnings.length > 0"
                        id="acknowledge"
                        v-model="acknowledged"
                        label="He revisado las advertencias y deseo aplicar la mutación."
                    ></UiCheckbox>
                    <div>
                        <ConfirmAction
                            permission="treasury.property_mutations.apply"
                            label="Aplicar mutación"
                            variant="primary"
                            :disabled="!canApply"
                            message="Se cancelarán los registros y propietarios actuales de cada línea y se inscribirán los nuevos. ¿Confirmar?"
                            @confirm="router.post(apply(mutation).url, { acknowledge_warnings: acknowledged }, { preserveScroll: true })"
                        ></ConfirmAction>
                    </div>
                </div>
            </UiPanel>

            <UiPanel v-else-if="mutation.status === 'applied'" title="Anulación">
                <p v-if="annulBlockers.length === 0">La mutación puede anularse: se restaurarán exactamente los datos que canceló.</p>
                <template v-else>
                    <p>No se puede anular porque:</p>
                    <ul class="list-disc pl-5">
                        <li v-for="blocker in annulBlockers" :key="blocker">{{ blocker }}</li>
                    </ul>
                </template>
            </UiPanel>
        </div>

        <UiPanel v-for="line in lines" :key="line.id">
            <template #title>
                <span class="flex flex-wrap items-center gap-2">
                    <strong>Línea {{ line.position }}</strong>
                    <UiBadge :tone="line.operation === 'cancel' ? 'danger' : 'success'" :label="line.operation_label"></UiBadge>
                    <span class="font-mono">{{ line.cadastral_code }}</span>
                    <span>Vigencia {{ line.fiscal_year }}</span>
                </span>
            </template>
            <template v-if="lineIssues(line).some((issue) => issue.severity === 'error')" #actions>
                <UiBadge tone="danger" label="Con errores"></UiBadge>
            </template>

            <div class="flex flex-col gap-2">
                <UiAlert v-for="issue in lineIssues(line)" :key="issue.id" :tone="issue.severity === 'error' ? 'danger' : 'warning'">
                    {{ issue.message }}
                    <span v-if="issue.acknowledged_at" class="text-muted">(aceptada {{ formatDatetime(issue.acknowledged_at) }})</span>
                </UiAlert>

                <UiTable :columns="comparisonColumns(line)" :rows="comparisonRows(line)" row-key="label" :striped="false">
                    <template #cell-label="{ row }"><span class="text-muted">{{ row.label }}</span></template>
                    <template #cell-before="{ row }"><span class="whitespace-pre-line">{{ row.before }}</span></template>
                    <template #cell-after="{ row }">
                        <span class="whitespace-pre-line" :class="{ 'font-semibold text-primary': row.isChanged }">{{ row.after }}</span>
                    </template>
                </UiTable>

                <details v-if="line.effects.length > 0">
                    <summary class="cursor-pointer">Cambios aplicados ({{ line.effects.length }})</summary>
                    <UiTable :columns="effectColumns" :rows="line.effects" class="mt-1">
                        <template #cell-from_record_id="{ row }">{{ row.from_record_id ? `desde ${row.from_record_id}` : '' }}</template>
                    </UiTable>
                </details>
            </div>
        </UiPanel>
    </Layout>
</template>
