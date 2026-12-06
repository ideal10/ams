<script setup lang="ts" generic="T extends Record<string, any>">
defineProps<{
    items: T[];
    emptyMessage?: string;
}>();
</script>

<template>
    <div v-if="items.length > 0" class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-3">
        <div v-for="(item, index) in items" :key="index" class="col">
            <slot :item="item" />
        </div>
    </div>

    <div v-else class="text-center py-5 text-muted">
        <i class="bi bi-inbox fs-1 d-block mb-2"></i>
        <p class="mb-0">{{ emptyMessage ?? 'No se encontraron resultados.' }}</p>
    </div>
</template>
