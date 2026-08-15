<script setup lang="ts">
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
    <span class="d-inline-flex align-items-center gap-1">
        <span :class="['status-dot--sm', active ? 'bg-success' : 'bg-danger']"></span>
        <span class="small">{{ active ? activeLabel : inactiveLabel }}</span>
    </span>
</template>
