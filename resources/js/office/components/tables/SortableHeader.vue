<script setup lang="ts">
import { UiIcon } from '@ideal10/stylebook';

/** A `<th>` of a slot-based table that sorts by its column when pressed. (`UiTable` columns sort with `sortable`.) */
const props = defineProps<{
    column: string;
    currentSort?: string;
    direction?: 'asc' | 'desc';
    label: string;
}>();

defineEmits<{ sort: [column: string] }>();

const isActive = () => props.currentSort === props.column;
const iconName = () => {
    if (!isActive()) {
        return 'sort';
    }

    return props.direction === 'asc' ? 'chevron-up' : 'chevron-down';
};
</script>

<template>
    <th :aria-sort="isActive() ? (direction === 'asc' ? 'ascending' : 'descending') : undefined">
        <button type="button" class="ui-table__sort" @click="$emit('sort', column)">
            {{ label }}
            <UiIcon :name="iconName()" size="sm"></UiIcon>
        </button>
    </th>
</template>
