<script setup lang="ts">
import ActionBarButton from '@/shared/components/ActionBarButton.vue';
import ActionBarLink from '@/shared/components/ActionBarLink.vue';
import { computed, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ConfirmAction from '@/office/components/actions/ConfirmAction.vue';
import StatusBadge from '@/office/components/status/StatusBadge.vue';
import ErrorAlert from '@/office/components/state/ErrorAlert.vue';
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

const props = defineProps<{
    mutation: PropertyMutation;
    lines: PropertyMutationShowLine[];
    issues: PropertyMutationIssue[];
    annulBlockers: string[];
}>();

const page = usePage<{ errors: Record<string, string> }>();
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

function ownersText(owners: { order: number; name: string; identification_number: string; is_main: boolean }[]): string {
    return owners.map((owner) => `${owner.order}. ${owner.name} (${owner.identification_number})${owner.is_main ? ' ★' : ''}`).join('\n') || '—';
}
</script>

<template>
    <Layout :title="`Mutación Predial #${mutation.consecutive}`">
        <template #actions>
            <ActionButtons
                create-route="office.treasury.property_mutations.create" :create-href="propertyMutationsRoutes.create().url"
                :search-href="propertyMutationsRoutes.index().url"
                :edit-href="isDraft && can('treasury.property_mutations.create') ? edit(mutation).url : undefined"
            >
                <ActionBarLink external v-if="mutation.document_path && can('treasury.property_mutations.download')" :href="downloadDocument(mutation).url" label="Descargar Soporte" icon="bi-paperclip"></ActionBarLink>
                <ActionBarLink :href="activityLog({ query: { property_mutation_id: mutation.id } }).url" label="Ver auditoría" icon="bi-clock-history"></ActionBarLink>
                <template v-if="isDraft && can('treasury.property_mutations.create')">
                    <ActionBarButton
                        label="Validar"
                        icon="bi-check2-circle"
                        @click="router.post(validateDraft(mutation).url, {}, { preserveScroll: true })"
                    ></ActionBarButton>
                    <ConfirmAction bar icon="bi-x-circle"
                        label="Descartar"
                        message="El borrador se descartará sin cambiar ningún predio. ¿Confirmar?"
                        @confirm="router.delete(destroy(mutation).url)"
                    ></ConfirmAction>
                </template>
                <ConfirmAction bar icon="bi-slash-circle"
                    v-if="mutation.status === 'applied'"
                    permission="treasury.property_mutations.annul"
                    label="Anular"
                    :disabled="annulBlockers.length > 0"
                    message="Anular restaura los registros y propietarios cancelados y desactiva los inscritos. ¿Confirmar?"
                    @confirm="router.patch(annul(mutation).url)"
                ></ConfirmAction>
            </ActionButtons>
        </template>

        <ErrorAlert v-if="page.props.errors?.error" :key="page.props.errors.error" :message="page.props.errors.error"></ErrorAlert>

        <div class="row g-3 mb-3">
            <div class="col-md-6">
                <div class="card h-100">
                    <div class="card-header">Datos de la mutación</div>
                    <div class="card-body">
                        <dl class="row mb-0 small">
                            <dt class="col-sm-5">Estado</dt>
                            <dd class="col-sm-7">
                                <StatusBadge :label="mutation.status_label" :variant="propertyMutationStatusVariants[mutation.status]"></StatusBadge>
                            </dd>
                            <dt class="col-sm-5">Documento soporte</dt>
                            <dd class="col-sm-7">{{ mutation.document_filename ?? '—' }}</dd>
                            <dt class="col-sm-5">Registrada</dt>
                            <dd class="col-sm-7">{{ formatDatetime(mutation.created_at) }} — {{ mutation.creator?.name ?? '—' }} ({{ mutation.ip ?? '—' }})</dd>
                            <dt class="col-sm-5">Última validación</dt>
                            <dd class="col-sm-7">{{ mutation.validated_at ? formatDatetime(mutation.validated_at) : 'Sin validar' }}</dd>
                            <template v-if="mutation.applied_at">
                                <dt class="col-sm-5">Aplicada</dt>
                                <dd class="col-sm-7">{{ formatDatetime(mutation.applied_at) }} — {{ mutation.applier?.name ?? '—' }}</dd>
                            </template>
                            <template v-if="mutation.annulled_at">
                                <dt class="col-sm-5">Anulada</dt>
                                <dd class="col-sm-7">{{ formatDatetime(mutation.annulled_at) }} — {{ mutation.annuller?.name ?? '—' }}</dd>
                            </template>
                            <dt class="col-sm-5">Identificador</dt>
                            <dd class="col-sm-7 font-monospace">{{ mutation.id }}</dd>
                        </dl>
                    </div>
                </div>
            </div>

            <div class="col-md-6">
                <div v-if="isDraft" class="card h-100">
                    <div class="card-header">Validación y aplicación</div>
                    <div class="card-body small">
                        <p v-if="!mutation.validated_at" class="mb-2">Valide el borrador para ver sus errores y advertencias antes de aplicarlo.</p>
                        <p v-else class="mb-2">
                            <span class="badge text-bg-danger me-1">{{ errors.length }} error(es)</span>
                            <span class="badge text-bg-warning">{{ warnings.length }} advertencia(s)</span>
                        </p>
                        <div v-for="issue in generalIssues" :key="issue.id" class="alert py-1 mb-1" :class="issue.severity === 'error' ? 'alert-danger' : 'alert-warning'">
                            {{ issue.message }}
                        </div>
                        <div v-if="mutation.validated_at && errors.length === 0 && warnings.length > 0" class="form-check my-2">
                            <input id="acknowledge" v-model="acknowledged" type="checkbox" class="form-check-input">
                            <label for="acknowledge" class="form-check-label">He revisado las advertencias y deseo aplicar la mutación.</label>
                        </div>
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
                <div v-else-if="mutation.status === 'applied'" class="card h-100">
                    <div class="card-header">Anulación</div>
                    <div class="card-body small">
                        <p v-if="annulBlockers.length === 0" class="mb-0">La mutación puede anularse: se restaurarán exactamente los datos que canceló.</p>
                        <template v-else>
                            <p class="mb-1">No se puede anular porque:</p>
                            <ul class="mb-0">
                                <li v-for="blocker in annulBlockers" :key="blocker">{{ blocker }}</li>
                            </ul>
                        </template>
                    </div>
                </div>
            </div>
        </div>

        <div v-for="line in lines" :key="line.id" class="card mb-3">
            <div class="card-header d-flex flex-wrap gap-2 align-items-center">
                <strong>Línea {{ line.position }}</strong>
                <span class="badge" :class="line.operation === 'cancel' ? 'text-bg-danger' : 'text-bg-success'">{{ line.operation_label }}</span>
                <span class="font-monospace">{{ line.cadastral_code }}</span>
                <span>Vigencia {{ line.fiscal_year }}</span>
                <span v-if="lineIssues(line).some((issue) => issue.severity === 'error')" class="badge text-bg-danger ms-auto">Con errores</span>
            </div>
            <div class="card-body">
                <div
                    v-for="issue in lineIssues(line)"
                    :key="issue.id"
                    class="alert py-1 mb-1 small"
                    :class="issue.severity === 'error' ? 'alert-danger' : 'alert-warning'"
                >
                    {{ issue.message }}
                    <span v-if="issue.acknowledged_at" class="text-secondary">(aceptada {{ formatDatetime(issue.acknowledged_at) }})</span>
                </div>

                <table class="table table-sm small mb-2 mt-2">
                    <thead>
                        <tr>
                            <th style="width: 20%"></th>
                            <th v-if="line.operation === 'cancel'">{{ isDraft ? 'Se cancelará' : 'Cancelado' }}</th>
                            <template v-else>
                                <th>{{ isDraft ? 'Actual' : 'Anterior' }}</th>
                                <th>{{ isDraft ? 'Se inscribirá' : 'Inscrito' }}</th>
                            </template>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="field in fields" :key="field.key">
                            <th class="fw-normal text-secondary">{{ field.label }}</th>
                            <td>{{ display(line.before.record?.[field.key], field.money) }}</td>
                            <td
                                v-if="line.operation === 'inscribe'"
                                :class="{ 'fw-semibold text-primary': changed(line.before.record?.[field.key], line[field.key]) }"
                            >
                                {{ display(line[field.key], field.money) }}
                            </td>
                        </tr>
                        <tr v-if="line.operation === 'inscribe'">
                            <th class="fw-normal text-secondary">Tipo / destino</th>
                            <td>—</td>
                            <td>{{ `${line.property_type?.name ?? '—'} / ${line.economic_destination?.name ?? '—'}` }}</td>
                        </tr>
                        <tr>
                            <th class="fw-normal text-secondary">Propietarios</th>
                            <td style="white-space: pre-line">{{ ownersText(line.before.owners) }}</td>
                            <td v-if="line.operation === 'inscribe'" style="white-space: pre-line">{{ ownersText(line.owners) }}</td>
                        </tr>
                    </tbody>
                </table>

                <details v-if="line.effects.length > 0" class="small">
                    <summary>Cambios aplicados ({{ line.effects.length }})</summary>
                    <table class="table table-sm mb-0 mt-1">
                        <tbody>
                            <tr v-for="effect in line.effects" :key="effect.id">
                                <td>{{ effect.action_label }}</td>
                                <td>{{ effect.subject }}</td>
                                <td class="font-monospace">{{ effect.subject_id }}</td>
                                <td class="font-monospace text-secondary">{{ effect.from_record_id ? `desde ${effect.from_record_id}` : '' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </details>
            </div>
        </div>
    </Layout>
</template>
