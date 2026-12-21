<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

defineProps<{ href: string }>();
</script>

<template>
    <Link class="ct-btn ct-btn-neutral ct-btn-sm" :href>
        <i class="bi bi-arrow-left"></i>
        <slot>Volver</slot>
    </Link>
</template>
