<script setup lang="ts">
import type { EntityLogoModel } from '@/admin/types/components';

// Logo of an entity or entity link ({ name, url, initials }), falling back to
// the name's initials on an emerald tile when no image has been uploaded.
// Size, radius and font size come from the caller's classes.
defineProps<{ model: EntityLogoModel }>();
</script>

<template>
    <span v-if="model.url" class="flex shrink-0 items-center justify-center overflow-hidden bg-white ring-1 ring-slate-200">
        <img :src="model.url" :alt="__('Logo de :name', { name: model.name })" class="h-full w-full object-contain p-[12%]" loading="lazy">
    </span>
    <span v-else class="flex shrink-0 items-center justify-center bg-emerald-100 font-extrabold text-emerald-700" aria-hidden="true">
        {{ model.initials }}
    </span>
</template>
