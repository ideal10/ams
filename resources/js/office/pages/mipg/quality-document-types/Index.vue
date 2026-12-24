<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import DocumentManagement from '@/office/layouts/DocumentManagement.vue';
import { UiBadge, UiButton, UiInput, UiModal, UiSelect, UiTable, UiTabs, type UiColumn } from '@ideal10/stylebook';
import { useArchiveRequest } from '@/office/composables/useArchiveRequest';
import { useMessages } from '@/office/composables/useMessages';
import { usePermissions } from '@/office/composables/usePermissions';
import { index as moduleIndex } from '@/routes/office/mipg';
import { store, store_policy, update, update_policy } from '@/routes/office/mipg/quality_document_types';
import type { QualityOption, QualityTypeOption } from '@/office/types/qualityDocuments';

/** The types of quality documents, and the policies the type Política is divided into. */
const props = defineProps<{ types: QualityTypeOption[]; policies: QualityOption[] }>();

const { can } = usePermissions();
const messages = useMessages();
const { busy, send } = useArchiveRequest();
const canManage = can('mipg.quality_documents.manage');
const tab = ref<'types' | 'policies'>('types');
const isType = computed(() => tab.value === 'types');
const rows = computed<(QualityOption & Partial<QualityTypeOption>)[]>(() => (isType.value ? props.types : props.policies));

const tabs = computed(() => [
    { key: 'types', label: `Tipos (${props.types.length})` },
    { key: 'policies', label: `Políticas (${props.policies.length})` },
]);
const columns = computed<UiColumn[]>(() => [
    { key: 'number', label: 'Código', align: 'center', fit: true },
    ...(isType.value ? [{ key: 'prefix', label: 'Prefijo', align: 'center' as const, fit: true }] : []),
    { key: 'name', label: 'Nombre' },
    { key: 'is_active', label: 'Estado', align: 'center', fit: true },
]);
const activeOptions = [{ value: true, label: 'Activo' }, { value: false, label: 'Inactivo' }];

const isOpen = ref(false);
/** null while creating. */
const current = ref<(QualityOption & Partial<QualityTypeOption>) | null>(null);
const form = reactive({ name: '', prefix: '', is_active: true });

function open(row: (QualityOption & Partial<QualityTypeOption>) | null) {
    if (canManage) {
        current.value = row;
        Object.assign(form, { name: row?.name ?? '', prefix: row?.prefix ?? '', is_active: row?.is_active ?? true });
        isOpen.value = true;
    }
}

async function save() {
    if (!form.name.trim() || (isType.value && !form.prefix.trim())) {
        messages.alert(isType.value ? 'Faltan el nombre o el prefijo.' : 'Falta el nombre.');
        return;
    }
    const number = current.value?.number;
    const route = isType.value ? (number ? update(number) : store()) : (number ? update_policy(number) : store_policy());
    const answer = await send(route, isType.value ? { ...form } : { name: form.name, is_active: form.is_active });
    if (answer) {
        isOpen.value = false;
        await messages.success(answer.message, 'Guardado');
        router.reload();
    }
}
</script>

<template>
    <DocumentManagement title="Tipos de Documento de Calidad" :enable-create="canManage" :back-href="moduleIndex().url" @create="open(null)">
        <p class="text-note text-muted">El prefijo del tipo es la tercera parte del código de sus documentos.<template v-if="canManage"> Abra uno con doble clic para editarlo.</template></p>
        <UiTabs :model-value="tab" :tabs="tabs" @update:model-value="tab = $event as 'types' | 'policies'"></UiTabs>

        <UiTable fill :columns="columns" :rows="rows" :row-key="(row) => `${tab}-${row.number}`" :openable="canManage" empty="No hay registros. Llegan con «Traer de Ideal 10» en Documentos de Calidad." @open="open">
            <template #cell-is_active="{ row }">
                <UiBadge :tone="row.is_active ? 'success' : 'danger'" :label="row.is_active ? 'Activo' : 'Inactivo'"></UiBadge>
            </template>
        </UiTable>

        <template #dialogs>
            <UiModal :model-value="isOpen" :title="`${current ? 'Editar' : 'Crear'} ${isType ? 'tipo de documento' : 'política'}`" @update:model-value="isOpen = $event">
                <div class="flex flex-col gap-gap">
                    <UiInput id="kind-name" v-model="form.name" label="Nombre" required :maxlength="isType ? 100 : 150"></UiInput>
                    <UiInput v-if="isType" id="kind-prefix" v-model="form.prefix" label="Prefijo" required maxlength="5" :disabled="current?.is_policy"></UiInput>
                    <UiSelect id="kind-active" v-model="form.is_active" label="Estado" required :options="activeOptions"></UiSelect>
                </div>
                <template #footer><UiButton variant="primary" icon="save" label="Guardar" :disabled="busy" @click="save"></UiButton></template>
            </UiModal>
        </template>
    </DocumentManagement>
</template>
