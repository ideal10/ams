<script setup lang="ts">
const props = defineProps<{
    column: string;
    currentSort?: string;
    direction?: 'asc' | 'desc';
    label: string;
}>();

defineEmits<{ sort: [column: string] }>();

const isActive = () => props.currentSort === props.column;
const iconClass = () => {
    if (!isActive()) return 'bi bi-arrow-down-up text-muted';
    return props.direction === 'asc' ? 'bi bi-sort-up' : 'bi bi-sort-down';
};
</script>

<template>
    <th class="sortable-header" style="cursor:pointer; user-select:none;" @click="$emit('sort', column)">
        {{ label }}
        <i :class="iconClass()" class="ms-1 small"></i>
    </th>
</template>
