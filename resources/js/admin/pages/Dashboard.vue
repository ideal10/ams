<script setup lang="ts">
// The Admin's home. For now the greeting and today's date; the section
// cards, recent activity and site visits come with the dashboard port.
import { usePage } from '@inertiajs/vue3';
import PageHeader from '@/admin/components/PageHeader.vue';
import AdminLayout from '@/admin/layouts/AdminLayout.vue';
import type { AdminPageProps } from '@/admin/types/AdminPageProps';

defineProps<{ today: string }>();

const page = usePage<AdminPageProps>();
</script>

<template>
    <AdminLayout>
        <template #header>
            <PageHeader :title="__('Panel de administración')" :in-tab="false" />
        </template>

        <div class="space-y-10">
            <div>
                <h2 class="text-lg font-bold text-slate-900">{{ __('Hola, :name', { name: page.props.auth.user?.name }) }}</h2>
                <p class="mt-1 text-sm text-slate-500">{{ today }}</p>
            </div>
        </div>
    </AdminLayout>
</template>
