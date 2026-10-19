<script setup lang="ts">
import { computed, ref } from 'vue';
import ActionButton from '@/private/components/actions/ActionButton.vue';
import Modal from '@/shared/components/Modal.vue';
import { usePermissions } from '@/private/composables/usePermissions';

const props = withDefaults(defineProps<{
    label: string;
    confirmLabel?: string;
    cancelLabel?: string;
    message?: string;
    variant?: 'danger' | 'warning' | 'primary';
    size?: 'sm' | 'md';
    disabled?: boolean;
    /** Permission needed to see the action; hidden without it. The server still enforces it. */
    permission?: string;
}>(), {
    confirmLabel: 'Confirmar',
    cancelLabel: 'Cancelar',
    variant: 'danger',
    size: 'sm',
});

const emit = defineEmits<{ confirm: [] }>();

const { can } = usePermissions();
const allowed = computed(() => !props.permission || can(props.permission));

const confirming = ref(false);

function confirm() {
    confirming.value = false;
    emit('confirm');
}
</script>

<template>
    <ActionButton
        v-if="allowed"
        :label="label"
        :size="size"
        variant="outline-secondary"
        :disabled="disabled"
        @click="confirming = true"
    ></ActionButton>

    <Modal v-if="allowed" v-model="confirming" title="Confirmar acción">
        <p v-if="message" class="mb-0">{{ message }}</p>

        <template #footer>
            <ActionButton :label="cancelLabel" :size="size" variant="outline-secondary" @click="confirming = false"></ActionButton>
            <ActionButton :label="confirmLabel" :size="size" :variant="variant" @click="confirm"></ActionButton>
        </template>
    </Modal>
</template>
