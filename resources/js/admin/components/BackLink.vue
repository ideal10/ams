<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import ChevronLeftIcon from '@/shared/ideal10/icons/ChevronLeftIcon.vue';

defineProps<{ href: string }>();
</script>

<template>
    <Link :href="href" class="mb-4 inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-sm font-semibold text-slate-600 shadow-sm transition hover:-translate-x-0.5 hover:border-emerald-200 hover:bg-emerald-50 hover:text-emerald-700">
        <ChevronLeftIcon class="h-4 w-4" />
        {{ __('Volver') }}
    </Link>
</template>
