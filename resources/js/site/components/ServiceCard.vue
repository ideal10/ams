<script setup lang="ts">
import CatalogIcon from '@/site/components/CatalogIcon.vue';

defineProps<{ name: string; description: string | null; svg: string }>();
</script>

<template>
    <div class="card-interactive group">
        <div class="icon-tile icon-tile-hover mb-3 size-9 dark:group-hover:bg-emerald-600 dark:group-hover:text-white">
            <CatalogIcon :svg="svg" />
        </div>
        <h3 class="text-sm font-bold leading-6 text-slate-900 dark:text-white">{{ name }}</h3>
        <p class="mt-2 text-sm leading-6 text-slate-600 dark:text-slate-300">{{ description }}</p>
    </div>
</template>
