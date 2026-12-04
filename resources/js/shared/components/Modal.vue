<script setup lang="ts">
import { onUnmounted, watch } from 'vue';

const props = withDefaults(defineProps<{
    modelValue: boolean;
    title?: string;
    size?: 'sm' | 'md' | 'lg' | 'xl';
}>(), {
    size: 'md',
});

const emit = defineEmits<{ 'update:modelValue': [value: boolean] }>();

function close() {
    emit('update:modelValue', false);
}

function onKeydown(event: KeyboardEvent) {
    if (event.key === 'Escape') {
        close();
    }
}

watch(() => props.modelValue, (open) => {
    if (open) {
        document.addEventListener('keydown', onKeydown);
    } else {
        document.removeEventListener('keydown', onKeydown);
    }
}, { immediate: true });

onUnmounted(() => document.removeEventListener('keydown', onKeydown));
</script>

<template>
    <Teleport to="body">
        <div
            v-if="modelValue"
            class="modal fade show d-block"
            tabindex="-1"
            role="dialog"
            aria-modal="true"
            @click.self="close"
        >
            <div :class="['modal-dialog', 'modal-dialog-centered', size !== 'md' ? `modal-${size}` : '']">
                <div class="modal-content">
                    <div v-if="title" class="modal-header">
                        <h5 class="modal-title">{{ title }}</h5>
                        <button type="button" class="btn-close" aria-label="Cerrar" @click="close"></button>
                    </div>
                    <div class="modal-body">
                        <slot></slot>
                    </div>
                    <div v-if="$slots.footer" class="modal-footer">
                        <slot name="footer"></slot>
                    </div>
                </div>
            </div>
        </div>
        <div v-if="modelValue" class="modal-backdrop fade show"></div>
    </Teleport>
</template>
