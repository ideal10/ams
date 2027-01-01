<script setup lang="ts">
import { UiButton, UiModuleCard } from '@ideal10/stylebook';
import { stylebookIcon } from '@/shared/stylebookIcon';
import Layout from '@/office/layouts/Default.vue';
import InfoCard from '@/office/components/layout/InfoCard.vue';
import EmptyState from '@/office/components/state/EmptyState.vue';
import LoadingState from '@/office/components/state/LoadingState.vue';
import PendingWorkList from '@/office/components/dashboard/PendingWorkList.vue';
import NavigationSearchBox from '@/office/components/navbars/NavigationSearchBox.vue';
import { formatTimestamp } from '@/office/formatting/dates';
import type { NavigationModuleSummary, PendingWorkCounter } from '@/office/types/Navigation';

interface RecentActivity {
    id: number,
    created_at: string | null,
    event: string | null,
    description: string,
    subject_type: string | null,
    subject_id: string | null,
}

defineProps<{
    modules: NavigationModuleSummary[],
    pendingWork?: PendingWorkCounter[],
    recentActivity?: RecentActivity[],
    activityLogHref: string | null,
}>();

const eventLabels: Record<string, string> = {
    created: 'Creó',
    updated: 'Editó',
    deleted: 'Eliminó',
    restored: 'Restauró',
};

function formatDate(value: string | null): string {
    return value ? formatTimestamp(value, 'es-CO') : '';
}
</script>

<template>
    <Layout title="Inicio">
        <EmptyState
            v-if="!modules.length"
            title="Sin módulos disponibles"
            message="Su usuario no tiene permisos en ningún módulo. Solicite acceso a un administrador."
            icon="lock"
        ></EmptyState>

        <template v-else>
            <div class="max-w-xl">
                <NavigationSearchBox></NavigationSearchBox>
            </div>

            <div class="grid grid-cols-1 gap-gap sm:grid-cols-2 xl:grid-cols-3">
                <UiModuleCard
                    v-for="module in modules"
                    :key="module.key"
                    row
                    :name="module.label"
                    :text="module.description"
                    :href="module.href"
                    :icon="stylebookIcon(module.icon)"
                ></UiModuleCard>
            </div>

            <div class="grid grid-cols-1 gap-gap lg:grid-cols-5">
                <div class="lg:col-span-2">
                    <PendingWorkList :counters="pendingWork"></PendingWorkList>
                </div>

                <div class="lg:col-span-3">
                    <InfoCard title="Mi actividad reciente" icon="clock-history">
                        <template v-if="activityLogHref" #actions>
                            <UiButton size="sm" label="Ver todo" :href="activityLogHref"></UiButton>
                        </template>

                        <LoadingState v-if="recentActivity === undefined" :rows="3"></LoadingState>

                        <p v-else-if="!recentActivity.length" class="m-0 text-note text-muted">Aún no hay actividad registrada.</p>

                        <ul v-else class="m-0 list-none p-0">
                            <li v-for="activity in recentActivity" :key="activity.id" class="flex justify-between gap-3 border-b border-line py-1 text-note">
                                <span>
                                    {{ eventLabels[activity.event ?? ''] ?? activity.description }}
                                    <strong>{{ activity.subject_type }}</strong>
                                </span>
                                <span class="whitespace-nowrap text-muted">{{ formatDate(activity.created_at) }}</span>
                            </li>
                        </ul>
                    </InfoCard>
                </div>
            </div>
        </template>
    </Layout>
</template>
