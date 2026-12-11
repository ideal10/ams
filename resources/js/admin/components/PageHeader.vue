<script setup lang="ts">
// The page's heading in the top bar. Also names the browser tab
// ("Servicios · Admin · IDEAL.10"); :in-tab="false" leaves just
// "Admin · IDEAL.10" (the dashboard).
import { Head } from '@inertiajs/vue3';

withDefaults(defineProps<{ title: string; inTab?: boolean }>(), { inTab: true });
</script>

<template>
    <Head :title="inTab ? title : ''" />
    <h1 class="text-xl font-bold tracking-tight text-slate-900">{{ title }}</h1>
</template>
