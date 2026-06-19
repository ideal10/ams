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
        <span
            :class="['rounded-circle', 'border', 'border-light', active ? 'bg-success' : 'bg-danger']"
            style="width: 0.75rem; height: 0.75rem; display: inline-block;"
        ></span>
        <span class="small">{{ active ? activeLabel : inactiveLabel }}</span>
    </span>
</template>
