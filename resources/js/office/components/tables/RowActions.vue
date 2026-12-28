<script setup lang="ts">
import { computed } from 'vue';
import { UiButton } from '@ideal10/stylebook';
import { usePermissions } from '@/office/composables/usePermissions';

/**
 * The `<td>` of a slot-based table with the buttons of a row: Editar, and
 * Eliminar that asks inline (Confirmar / Cancelar). Tables built with `UiTable`
 * open a row with a double click and use its `removable` button instead.
 */
const props = withDefaults(defineProps<{
    editLabel?: string;
    showEdit?: boolean;
    showDelete?: boolean;
    deleteLabel?: string;
    confirmDelete?: boolean;
    processing?: boolean;
    /** Permission needed to see these actions; the cell stays empty without it. */
    permission?: string;
}>(), {
    editLabel: 'Editar',
    showEdit: true,
    showDelete: false,
    deleteLabel: 'Eliminar',
    confirmDelete: true,
    processing: false,
});

defineEmits<{ edit: []; delete: [] }>();

const { can } = usePermissions();
const allowed = computed(() => !props.permission || can(props.permission));

const confirming = defineModel<boolean>('confirming', { default: false });
</script>

<template>
    <td class="text-center whitespace-nowrap">
        <span v-if="allowed" class="inline-flex flex-wrap items-center justify-center gap-1">
            <UiButton v-if="showEdit" size="sm" :label="editLabel" :disabled="processing" @click="$emit('edit')"></UiButton>

            <template v-if="showDelete">
                <template v-if="confirmDelete && confirming">
                    <UiButton variant="danger" size="sm" label="Confirmar" :disabled="processing" @click="$emit('delete'); confirming = false"></UiButton>
                    <UiButton size="sm" label="Cancelar" @click="confirming = false"></UiButton>
                </template>
                <UiButton v-else variant="danger-outline" size="sm" :label="deleteLabel" :disabled="processing" @click="confirming = true"></UiButton>
            </template>

            <slot></slot>
        </span>
    </td>
</template>
