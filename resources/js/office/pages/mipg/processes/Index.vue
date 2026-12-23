<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import DocumentManagement from '@/office/layouts/DocumentManagement.vue';
import { UiAlert, UiBadge, UiButton, UiFormGrid, UiFormRow, UiInput, UiModal, UiSelect, UiTable, type UiColumn } from '@ideal10/stylebook';
import IaPersonField from '@/office/components/internal-audit/IaPersonField.vue';
import { useArchiveRequest, type Written } from '@/office/composables/useArchiveRequest';
import { useMessages } from '@/office/composables/useMessages';
import { usePermissions } from '@/office/composables/usePermissions';
import { plain } from '@/office/formatting/archive';
import { index as moduleIndex } from '@/routes/office/mipg';
import { bring, store, update } from '@/routes/office/mipg/processes';
import type { Dependency, QualityProcess } from '@/office/types/internalAudit';

/** The processes of the entity. Ideal 10 keeps a copy for its quality documents. */
const props = defineProps<{ processes: QualityProcess[]; classifications: Record<string, string>; dependencies: Dependency[] }>();

const { can } = usePermissions();
const messages = useMessages();
const { busy, send } = useArchiveRequest();
const canManage = can('mipg.processes.manage');

const filters = reactive({ search: '', classification: '' });
const shown = computed(() => props.processes.filter((process) => (!filters.classification || process.classification === filters.classification)
    && plain(`${process.number} ${process.prefix} ${process.name} ${process.owner_name} ${process.dependency_name}`).includes(plain(filters.search))));

const isOpen = ref(false);
/** null while creating. */
const current = ref<QualityProcess | null>(null);
const form = reactive({ name: '', classification: '2', prefix: '', is_active: true, dependency_code: null as number | null, owner_identification: '', owner_name: '' });
/** The active dependencies, and the one it has even if it no longer is. */
const dependencyOptions = computed(() => (current.value?.dependency_code && !props.dependencies.some(({ code }) => code === current.value?.dependency_code)
    ? [{ code: current.value.dependency_code, name: current.value.dependency_name }, ...props.dependencies]
    : props.dependencies));

const classificationOptions = computed(() => Object.entries(props.classifications).map(([value, label]) => ({ value, label })));
const classificationFilterOptions = computed(() => [{ value: '', label: 'Todas' }, ...classificationOptions.value]);
const dependencySelectOptions = computed(() => [{ value: '', label: 'Ninguna' }, ...dependencyOptions.value.map(({ code, name }) => ({ value: code, label: name }))]);
const activeOptions = [{ value: true, label: 'Activo' }, { value: false, label: 'Inactivo' }];

const columns: UiColumn[] = [
    { key: 'number', label: 'Código', align: 'center', fit: true },
    { key: 'prefix', label: 'Prefijo', align: 'center', fit: true },
    { key: 'name', label: 'Proceso' },
    { key: 'classification_label', label: 'Clase' },
    { key: 'owner_name', label: 'Responsable', secondary: 'dependency_name' },
    { key: 'is_active', label: 'Estado', align: 'center', fit: true },
];

function open(process: QualityProcess | null) {
    if (!canManage) {
        return;
    }
    current.value = process;
    Object.assign(form, {
        name: process?.name ?? '', classification: process?.classification ?? '2', prefix: process?.prefix ?? '', is_active: process?.is_active ?? true,
        dependency_code: process?.dependency_code ?? null, owner_identification: process?.owner_identification ?? '', owner_name: process?.owner_name ?? '',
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
    if (!form.name.trim() || !form.prefix.trim()) {
        messages.alert('Faltan el nombre o el prefijo.');
        return;
    }
    const changesPrefix = current.value !== null && current.value.prefix !== form.prefix.trim().toUpperCase();
    if (await messages.confirm(current.value ? '¿Guardar los cambios?' : '¿Guardar el proceso?', changesPrefix ? 'El prefijo nuevo solo sale en los documentos de calidad que se creen desde ahora.' : '')) {
        finish(await send(current.value ? update(current.value.number) : store(), { ...form }));
    }
}

async function bringAll() {
    if (await messages.confirm('¿Traer los procesos de Ideal 10?', 'Desde ahora se crean y editan en esta pantalla. Los códigos no cambian y Documentos de Calidad sigue igual.')) {
        finish(await send(bring()));
    }
}
</script>

<template>
    <DocumentManagement title="Procesos" :enable-create="canManage && processes.length > 0" :back-href="moduleIndex().url" @create="open(null)">
        <UiFormRow>
            <UiInput id="process-search" v-model="filters.search" type="search" label="Buscar" placeholder="Código, prefijo, nombre o responsable" class="ui-span-2"></UiInput>
            <UiSelect id="process-class" v-model="filters.classification" label="Clase" :options="classificationFilterOptions"></UiSelect>
            <UiButton v-if="canManage" :variant="processes.length ? 'outline' : 'primary'" icon="download" label="Traer de Ideal 10" title="Copia los procesos que falten o hayan cambiado" :disabled="busy" @click="bringAll"></UiButton>
        </UiFormRow>
        <h2 class="text-note font-semibold text-copy">Resultados: {{ shown.length }}</h2>
        <p class="text-note text-muted">Documentos de Calidad y el mapa de procesos de Ideal 10 usan estos mismos procesos.<template v-if="canManage && processes.length"> Abra uno con doble clic para editarlo.</template></p>

        <UiTable
            fill
            :columns="columns"
            :rows="shown"
            :openable="canManage"
            :empty="processes.length ? 'Nada coincide con la búsqueda.' : 'Todavía no se han traído los procesos de Ideal 10.'"
            @open="open"
        >
            <template #cell-owner_name="{ row }">
                {{ row.owner_name || '—' }}<span v-if="row.dependency_name" class="ui-secondary">{{ row.dependency_name }}</span>
            </template>
            <template #cell-is_active="{ row }">
                <UiBadge :tone="row.is_active ? 'success' : 'danger'" :label="row.is_active ? 'Activo' : 'Inactivo'"></UiBadge>
            </template>
        </UiTable>

        <template #dialogs>
            <UiModal :model-value="isOpen" size="lg" :title="current ? `Proceso ${current.number}` : 'Nuevo proceso'" @update:model-value="isOpen = $event">
                <div class="flex flex-col gap-gap">
                    <UiAlert v-if="!dependencies.length" tone="warning">Ideal 10 no responde y también guarda los procesos: por ahora no se pueden cambiar.</UiAlert>
                    <UiFormGrid :columns="2">
                        <UiInput id="process-name" v-model="form.name" label="Nombre" required maxlength="100" class="ui-span-2"></UiInput>
                        <UiInput id="process-prefix" v-model="form.prefix" label="Prefijo" required :maxlength="Math.max(3, current?.prefix.length ?? 0)" placeholder="Hasta 3 letras"></UiInput>
                        <UiSelect id="process-classification" v-model="form.classification" label="Clase" required :options="classificationOptions"></UiSelect>
                        <UiSelect
                            id="process-dependency"
                            label="Dependencia"
                            :model-value="form.dependency_code ?? ''"
                            :options="dependencySelectOptions"
                            @update:model-value="(value) => (form.dependency_code = value === '' || value === null ? null : Number(value))"
                        ></UiSelect>
                        <UiSelect id="process-active" v-model="form.is_active" label="Estado" required :options="activeOptions"></UiSelect>
                        <div class="ui-span-2">
                            <IaPersonField v-model="form.owner_identification" v-model:name="form.owner_name" label="Responsable" empty="Quien responde las auditorías del proceso. Clic para buscar"></IaPersonField>
                        </div>
                    </UiFormGrid>
                </div>
                <template #footer><UiButton variant="primary" icon="save" label="Guardar" :disabled="busy" @click="save"></UiButton></template>
            </UiModal>
        </template>
    </DocumentManagement>
</template>
