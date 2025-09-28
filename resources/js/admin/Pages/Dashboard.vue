<script setup lang="ts">
import Layout from '@/admin/Layouts/Default.vue';
import ActionButtons from '@/shared/Components/ActionButtons.vue';
</script>

<template>
    <Layout title="Dashboard">
        <template #actions>
            <ActionButtons disable-go-back></ActionButtons>
        </template>
    </Layout>
</template>
