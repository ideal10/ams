<script setup lang="ts">
import { UiModal } from '@ideal10/stylebook';

defineProps<{ title: string; large?: boolean }>();

const emit = defineEmits<{ close: [] }>();
</script>

<template>
    <UiModal :model-value="true" :title="title" :size="large ? 'lg' : 'md'" @close="emit('close')">
        <slot></slot>
        <template v-if="$slots.footer" #footer><slot name="footer"></slot></template>
    </UiModal>
</template>
