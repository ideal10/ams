<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { UiAlert, UiBadge, UiButton, UiDateInput, UiDetails, UiFormGrid, UiFormRow, UiInput, UiModal, UiSelect, UiTable, UiTextarea, type UiColumn } from '@ideal10/stylebook';
import DocumentManagement from '@/office/layouts/DocumentManagement.vue';
import IaPersonField from '@/office/components/internal-audit/IaPersonField.vue';
import { useArchiveRequest, type Written } from '@/office/composables/useArchiveRequest';
import { useMessages } from '@/office/composables/useMessages';
import { usePermissions } from '@/office/composables/usePermissions';
import { counted, plain, shortDate } from '@/office/formatting/archive';
import { recordOptions } from '@/office/formatting/internalAudit';
import { index as moduleIndex } from '@/routes/office/mipg';
import { add_processes, store, update } from '@/routes/office/mipg/internal_audit/units';
import type { AuditUnit, Dependency, UnitKind } from '@/office/types/internalAudit';

/** What internal control may audit: the processes and whatever else is added by hand. */
const props = defineProps<{ units: AuditUnit[]; missingProcesses: number; kinds: Record<UnitKind, string>; dependencies: Dependency[]; today: string }>();

const { can } = usePermissions();
const messages = useMessages();
const { busy, send } = useArchiveRequest();
const canDirect = can('mipg.internal_audit.direct');

const filters = reactive({ search: '', kind: '' });
const shown = computed(() => props.units.filter((unit) => (!filters.kind || unit.kind === filters.kind)
    && plain(`${unit.number} ${unit.name} ${unit.owner_name} ${unit.dependency_name}`).includes(plain(filters.search))));
/** A process is added from Procesos, never by hand. */
const kindsByHand = computed(() => Object.entries(props.kinds).filter(([kind]) => kind !== 'process'));

const COLUMNS: UiColumn[] = [
    { key: 'number', label: 'Código', align: 'center', width: '5rem' },
    { key: 'name', label: 'Unidad auditable' },
    { key: 'kind_label', label: 'Tipo', secondary: 'process_class' },
    { key: 'owner_name', label: 'Responsable', secondary: 'dependency_name' },
    { key: 'last_audited_on', label: 'Última auditoría', nowrap: true, align: 'center', format: (value) => shortDate(value) || 'Nunca' },
    { key: 'legal_basis', label: 'Obligatoria', align: 'center' },
    { key: 'is_auditable', label: 'Estado', align: 'center' },
];
const kindOptions = [{ value: '', label: 'Todos' }, ...recordOptions(props.kinds)];
const activeOptions = [{ value: true, label: 'Activa' }, { value: false, label: 'Inactiva' }];

const isOpen = ref(false);
/** null while creating. */
const current = ref<AuditUnit | null>(null);
const form = reactive({ kind: 'dependency' as UnitKind, name: '', dependency_code: null as number | null, owner_identification: '', owner_name: '', legal_basis: '', last_audited_on: '', notes: '', is_active: true });
const isProcess = computed(() => form.kind === 'process');
const dependencyChoices = computed(() => (current.value?.dependency_code && !props.dependencies.some(({ code }) => code === current.value?.dependency_code)
    ? [{ code: current.value.dependency_code, name: current.value.dependency_name }, ...props.dependencies]
    : props.dependencies));
const dependencyOptions = computed(() => dependencyChoices.value.map(({ code, name }) => ({ value: code, label: name })));
const handKindOptions = computed(() => kindsByHand.value.map(([value, label]) => ({ value, label })));
const processDetails = computed(() => [{ label: 'Proceso', value: form.name }, { label: 'Responsable', value: form.owner_name || 'Sin responsable' }]);
const emptyText = computed(() => (props.units.length ? 'Nada coincide con la búsqueda.' : 'El universo está vacío: empiece por agregar los procesos.'));

function open(unit: AuditUnit | null) {
    if (!canDirect) {
        return;
    }
    current.value = unit;
    Object.assign(form, {
        kind: unit?.kind ?? 'dependency', name: unit?.name ?? '', dependency_code: unit?.dependency_code ?? null, owner_identification: unit?.owner_identification ?? '', owner_name: unit?.owner_name ?? '',
        legal_basis: unit?.legal_basis ?? '', last_audited_on: unit?.last_audited_on ?? '', notes: unit?.notes ?? '', is_active: unit?.is_active ?? true,
    });
    isOpen.value = true;
}

async function finish(answer: Written | null) {
    if (answer) {
        await messages.success(answer.message, 'Guardado');
        isOpen.value = false;
        router.reload();
    }
}

async function save() {
    if (!isProcess.value && !form.name.trim()) {
        messages.alert('Escriba el nombre.');
        return;
    }
    if (await messages.confirm('¿Está seguro de guardar?')) {
        finish(await send(current.value ? update(current.value.number) : store(), { ...form }));
    }
}

const addProcesses = async () => finish(await send(add_processes()));
</script>

<template>
    <DocumentManagement title="Universo de auditoría" :enable-create="canDirect" :back-href="moduleIndex().url" @create="open(null)">
        <UiAlert v-if="missingProcesses" tone="warning" :message="`Hay ${counted(missingProcesses, 'proceso activo', 'procesos activos')} sin agregar al universo.`">
            <template v-if="canDirect" #actions><UiButton variant="primary" icon="add" label="Agregar procesos" :disabled="busy" @click="addProcesses"></UiButton></template>
        </UiAlert>
        <UiFormRow>
            <UiInput v-model="filters.search" type="search" label="Buscar" placeholder="Código, nombre o responsable" class="ui-span-2"></UiInput>
            <UiSelect v-model="filters.kind" label="Tipo" :options="kindOptions"></UiSelect>
        </UiFormRow>
        <h2 class="ui-page__title">Resultados: {{ shown.length }}</h2>
        <UiAlert tone="info" :message="`Todo lo que Control Interno puede auditar. De aquí sale el Plan Anual.${canDirect ? ' Abra una unidad con doble clic para editarla.' : ''}`"></UiAlert>
        <UiTable :columns="COLUMNS" :rows="shown" :openable="canDirect" :empty="emptyText" @open="open">
            <template #cell-owner_name="{ row }">{{ row.owner_name || 'Sin responsable' }}<span v-if="row.dependency_name" class="ui-secondary">{{ row.dependency_name }}</span></template>
            <template #cell-legal_basis="{ row }"><span :title="row.legal_basis">{{ row.legal_basis ? 'Sí' : '' }}</span></template>
            <template #cell-is_auditable="{ row }"><UiBadge :tone="row.is_auditable ? 'success' : 'danger'" :label="row.is_auditable ? 'Activa' : 'Inactiva'"></UiBadge></template>
        </UiTable>

        <template #dialogs>
            <UiModal v-if="isOpen" :model-value="true" size="lg" :title="current ? `Unidad auditable ${current.number}` : 'Nueva unidad auditable'" @update:model-value="isOpen = false">
                <div class="flex flex-col gap-gap">
                    <UiAlert v-if="isProcess" tone="info" message="El nombre y el responsable se cambian en Parametrización › Procesos."></UiAlert>
                    <UiDetails v-if="isProcess" :items="processDetails"></UiDetails>
                    <UiFormGrid :columns="3">
                        <template v-if="!isProcess">
                            <UiSelect v-model="form.kind" label="Tipo" required :options="handKindOptions"></UiSelect>
                            <UiInput v-model="form.name" label="Nombre" required maxlength="200" class="ui-span-2"></UiInput>
                            <UiSelect :model-value="form.dependency_code ?? ''" label="Dependencia" placeholder="Ninguna" :options="dependencyOptions" @update:model-value="form.dependency_code = $event === '' ? null : Number($event)"></UiSelect>
                            <IaPersonField v-model="form.owner_identification" v-model:name="form.owner_name" label="Responsable" empty="Quien responde sus auditorías. Clic para buscar"></IaPersonField>
                        </template>
                        <UiDateInput v-model="form.last_audited_on" label="Última auditoría" :max="today"></UiDateInput>
                        <UiSelect v-model="form.is_active" label="Estado" required :options="activeOptions"></UiSelect>
                        <UiInput v-model="form.legal_basis" label="Norma que obliga a auditarla" hint="si la hay, entra al plan sin priorizarla" maxlength="300" class="ui-span-full"></UiInput>
                        <UiTextarea v-model="form.notes" label="Observaciones" :rows="2" maxlength="1000" class="ui-span-full"></UiTextarea>
                    </UiFormGrid>
                </div>
                <template #footer><UiButton variant="primary" icon="check" label="Guardar" :disabled="busy" @click="save"></UiButton></template>
            </UiModal>
        </template>
    </DocumentManagement>
</template>
