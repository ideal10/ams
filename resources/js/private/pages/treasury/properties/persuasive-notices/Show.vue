<script setup lang="ts">
import Layout from '@/private/layouts/Default.vue';

defineProps<{
    property: unknown;
    notice: unknown;
}>();
</script>

<template>
    <Layout title="Factura Persuasiva">
        <p class="text-muted">Detalle de la factura persuasiva.</p>
    </Layout>
</template>
