<script setup lang="ts">
import { computed } from 'vue';
import { UiButton } from '@ideal10/stylebook';

const props = withDefaults(defineProps<{
    label?: string;
    processing?: boolean;
    size?: 'sm' | 'md';
    variant?: 'primary' | 'secondary' | 'outline-primary' | 'outline-secondary';
}>(), {
    label: 'Reintentar',
    processing: false,
    size: 'sm',
    variant: 'outline-secondary',
});

defineEmits<{ retry: [] }>();

const uiVariants = {
    'primary': 'primary',
    'secondary': 'secondary',
    'outline-primary': 'outline',
    'outline-secondary': 'outline',
} as const;

const uiVariant = computed(() => uiVariants[props.variant]);
</script>

<template>
    <UiButton :variant="uiVariant" :size="size" :label="label" :loading="processing" @click="$emit('retry')"></UiButton>
</template>
