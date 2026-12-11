<script setup lang="ts">
import AdminIcon from '@/admin/components/AdminIcon.vue';

// "Ver en el sitio": opens the public page in a new tab.
defineProps<{ href: string }>();
</script>

<template>
    <a :href="href" target="_blank" rel="noopener" class="mb-4 inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-sm font-semibold text-slate-600 shadow-sm transition hover:border-emerald-200 hover:bg-emerald-50 hover:text-emerald-700">
        {{ __('Ver en el sitio') }}
        <AdminIcon name="arrow-up-right" class="h-4 w-4" />
    </a>
</template>
