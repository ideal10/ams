<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { Method } from '@inertiajs/core';

withDefaults(defineProps<{ href: string; method?: Method; as?: string }>(), { method: 'get', as: 'a' });
</script>

<template>
    <Link :href="href" :method="method" :as="as" class="block w-full px-4 py-2 text-start text-sm leading-5 text-slate-700 hover:bg-emerald-50 hover:text-emerald-700 focus:outline-none focus:bg-emerald-50 transition duration-150 ease-in-out"><slot /></Link>
</template>
