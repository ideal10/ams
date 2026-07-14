<script setup lang="ts">
import Layout from '@/private/layouts/Default.vue';

defineProps<{
    title: string;
}>();
</script>

<template>
    <Layout :title="title">
        <div class="px-3">
            <p class="text-muted">Este módulo aún no ha sido migrado a AMS 0.2.</p>
        </div>
    </Layout>
</template>
