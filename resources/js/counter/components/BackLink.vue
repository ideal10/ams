<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

defineProps<{ href: string }>();
</script>

<template>
    <Link class="btn btn-sm btn-outline-secondary" :href>
        <slot>Volver</slot>
    </Link>
</template>
