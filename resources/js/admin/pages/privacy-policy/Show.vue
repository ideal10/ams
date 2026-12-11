<script setup lang="ts">
import { index } from '@/actions/App/Http/Controllers/PrivacyPolicyController';
import BackLink from '@/admin/components/BackLink.vue';
import PageHeader from '@/admin/components/PageHeader.vue';
import PolicyLifetime from '@/admin/components/PolicyLifetime.vue';
import AdminLayout from '@/admin/layouts/AdminLayout.vue';
import type { PolicyLifetimeData } from '@/admin/types/components';

// A published version, exactly as it was shown. See PrivacyPolicyController::show()
defineProps<{ version: PolicyLifetimeData & { html: string; accepted: number } }>();
</script>

<template>
    <AdminLayout>
        <template #header>
            <PageHeader :title="__('Política de datos · versión :number', { number: version.number })" />
        </template>

        <BackLink :href="index.url()" />

        <div class="grid gap-6 lg:grid-cols-[1fr_20rem]">
            <article class="card component-prose" v-html="version.html"></article>

            <div class="card h-fit text-sm">
                <PolicyLifetime :policy="version" />
                <p class="mt-3 border-t border-slate-100 pt-3 text-slate-500">{{ __(':count mensajes de contacto aceptaron esta versión.', { count: version.accepted }) }}</p>
            </div>
        </div>
    </AdminLayout>
</template>
