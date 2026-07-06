<script setup lang="ts">
import Layout from '@/private/layouts/Default.vue';

defineProps<{
    property: unknown;
    notices: unknown;
}>();
</script>

<template>
    <Layout title="Facturas Persuasivas">
        <p class="text-muted">Facturas persuasivas del predio.</p>
    </Layout>
</template>
