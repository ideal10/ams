<script setup lang="ts" generic="T extends Record<string, any>">
defineProps<{
    items: T[];
    emptyMessage?: string;
}>();
</script>

<template>
    <div v-if="items.length > 0" class="tw:grid tw:grid-cols-1 tw:gap-4 tw:md:grid-cols-2 tw:lg:grid-cols-3">
        <div v-for="(item, index) in items" :key="index">
            <slot :item="item" />
        </div>
    </div>

    <div v-else class="tw:py-12 tw:text-center tw:text-slate-500">
        <i class="bi bi-inbox tw:mb-2 tw:block tw:text-4xl tw:text-slate-300"></i>
        <p class="tw:text-sm">{{ emptyMessage ?? 'No se encontraron resultados.' }}</p>
    </div>
</template>
