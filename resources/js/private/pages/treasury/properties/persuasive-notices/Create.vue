<script setup lang="ts">
import Layout from '@/private/layouts/Default.vue';

defineProps<{
    property: unknown;
    assessments: unknown[];
}>();
</script>

<template>
    <Layout title="Nueva Factura Persuasiva">
        <p class="text-muted">Formulario de factura persuasiva.</p>
    </Layout>
</template>
