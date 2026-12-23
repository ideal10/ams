<script setup lang="ts">
import { UiPagination } from '@ideal10/stylebook';

defineProps<{ page: number; pages: number }>();

defineEmits<{ go: [page: number] }>();
</script>

<template>
    <UiPagination v-if="pages > 1" :page="page" :pages="pages" aria-label="Páginas" @change="$emit('go', $event)"></UiPagination>
</template>
