<script setup lang="ts">
import Layout from '@/private/layouts/Default.vue';

defineProps<{
    notices: unknown;
}>();
</script>

<template>
    <Layout title="Facturas Persuasivas">
        <p class="text-muted">Listado de facturas persuasivas.</p>
    </Layout>
</template>
