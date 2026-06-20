<script setup lang="ts">
import { ref } from 'vue';

withDefaults(defineProps<{
    label: string;
    confirmLabel?: string;
    cancelLabel?: string;
    message?: string;
    variant?: 'danger' | 'warning' | 'primary';
    size?: 'sm' | 'md';
    disabled?: boolean;
}>(), {
    confirmLabel: 'Confirmar',
    cancelLabel: 'Cancelar',
    variant: 'danger',
    size: 'sm',
});

const emit = defineEmits<{ confirm: [] }>();

const confirming = ref(false);

function request() {
    confirming.value = true;
}

function confirm() {
    confirming.value = false;
    emit('confirm');
}

function cancel() {
    confirming.value = false;
}
</script>

<template>
    <span class="d-inline-flex align-items-center gap-1">
        <button
            v-if="!confirming"
            type="button"
            :class="['btn', `btn-${size}`, 'btn-outline-secondary']"
            :disabled="disabled"
            @click="request"
        >
            {{ label }}
        </button>

        <template v-else>
            <span v-if="message" class="small text-muted">{{ message }}</span>
            <button type="button" :class="['btn', `btn-${size}`, `btn-${variant}`]" @click="confirm">
                {{ confirmLabel }}
            </button>
            <button type="button" :class="['btn', `btn-${size}`, 'btn-outline-secondary']" @click="cancel">
                {{ cancelLabel }}
            </button>
        </template>
    </span>
</template>
