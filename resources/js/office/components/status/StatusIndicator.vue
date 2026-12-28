<script setup lang="ts">
import { UiBadge } from '@ideal10/stylebook';

/** Active or inactive, as a badge with a dot. */
withDefaults(defineProps<{
    active: boolean;
    activeLabel?: string;
    inactiveLabel?: string;
}>(), {
    activeLabel: 'Activo',
    inactiveLabel: 'Inactivo',
});
</script>

<template>
    <UiBadge :tone="active ? 'success' : 'danger'" :label="active ? activeLabel : inactiveLabel" dot></UiBadge>
</template>
