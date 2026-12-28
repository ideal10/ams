<script setup lang="ts">
import { computed } from 'vue';
import { UiBadge } from '@ideal10/stylebook';

/**
 * A small label for something that is not the state of a document (that one is
 * `UiStatus`, which colors its table cell). The Bootstrap variants are kept:
 * `secondary` is the neutral tone, `primary` the green.
 */
const props = withDefaults(defineProps<{
    label: string;
    variant?: 'success' | 'danger' | 'warning' | 'secondary' | 'info' | 'primary';
    pill?: boolean;
}>(), {
    variant: 'secondary',
    pill: true,
});

const tone = computed(() => (props.variant === 'secondary' ? 'neutral' : props.variant));
</script>

<template>
    <UiBadge :tone="tone" :label="label" :pill="pill"></UiBadge>
</template>
