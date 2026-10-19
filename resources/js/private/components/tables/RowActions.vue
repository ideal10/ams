<script setup lang="ts">
import { computed } from 'vue';
import { usePermissions } from '@/private/composables/usePermissions';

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
    <td class="text-center text-nowrap">
        <template v-if="allowed">
        <button
            v-if="showEdit"
            class="btn btn-sm btn-outline-secondary me-1"
            :disabled="processing"
            @click="$emit('edit')"
        >
            {{ editLabel }}
        </button>

        <template v-if="showDelete">
            <template v-if="confirmDelete && confirming">
                <button class="btn btn-sm btn-danger me-1" :disabled="processing" @click="$emit('delete'); confirming = false">
                    Confirmar
                </button>
                <button class="btn btn-sm btn-outline-secondary" @click="confirming = false">Cancelar</button>
            </template>
            <button v-else class="btn btn-sm btn-outline-danger" :disabled="processing" @click="confirming = true">
                {{ deleteLabel }}
            </button>
        </template>

        <slot></slot>
        </template>
    </td>
</template>
