<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

defineProps<{ href: string; label: string }>();
</script>

<template>
    <div class="mb-4 flex justify-end">
        <Link :href="href" class="btn-primary !px-4 !py-2 text-xs">{{ label }}</Link>
    </div>
</template>
