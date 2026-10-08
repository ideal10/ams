<script setup lang="ts">
import Table from '@/shared/components/Table.vue';
import EmptyState from '@/private/components/state/EmptyState.vue';
import LoadingState from '@/private/components/state/LoadingState.vue';
import PaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';

withDefaults(defineProps<{
    paginator?: LengthAwarePaginator<any>;
    items?: any[];
    loading?: boolean;
    emptyTitle?: string;
    emptyMessage?: string;
}>(), {
    loading: false,
    emptyTitle: 'No hay registros.',
    emptyMessage: 'Ajusta los filtros o crea un nuevo registro.',
});

const rows = (p?: LengthAwarePaginator<any>, i?: any[]) => p?.data ?? i ?? [];
</script>

<template>
    <LoadingState v-if="loading"></LoadingState>

    <template v-else>
        <EmptyState
            v-if="rows(paginator, items).length === 0"
            :title="emptyTitle"
            :message="emptyMessage"
        ></EmptyState>

        <template v-else>
            <Table pub>
                <template #headers>
                    <slot name="headers"></slot>
                </template>
                <template #rows>
                    <slot name="rows" :items="rows(paginator, items)"></slot>
                </template>
            </Table>

            <PaginatorLinks v-if="paginator && rows(paginator).length > 0" :paginator="paginator"></PaginatorLinks>
        </template>
    </template>
</template>
