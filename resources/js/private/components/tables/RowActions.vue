<script setup lang="ts">
withDefaults(defineProps<{
    editLabel?: string;
    showEdit?: boolean;
    showDelete?: boolean;
    deleteLabel?: string;
    confirmDelete?: boolean;
    processing?: boolean;
}>(), {
    editLabel: 'Editar',
    showEdit: true,
    showDelete: false,
    deleteLabel: 'Eliminar',
    confirmDelete: true,
    processing: false,
});

defineEmits<{ edit: []; delete: [] }>();

const confirming = defineModel<boolean>('confirming', { default: false });
</script>

<template>
    <td class="text-center text-nowrap">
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
    </td>
</template>
