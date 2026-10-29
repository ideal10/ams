<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import InfoCard from '@/private/components/layout/InfoCard.vue';
import EmptyState from '@/private/components/state/EmptyState.vue';
import LoadingState from '@/private/components/state/LoadingState.vue';
import PendingWorkList from '@/private/components/dashboard/PendingWorkList.vue';
import NavigationSearchBox from '@/private/components/navbars/NavigationSearchBox.vue';
import type { NavigationModuleSummary, PendingWorkCounter } from '@/private/types/Navigation';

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
    return value ? new Date(value).toLocaleString('es-CO') : '';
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
            <div class="mb-4" style="max-width: 36rem;">
                <NavigationSearchBox></NavigationSearchBox>
            </div>

            <div class="row g-3 mb-4">
                <div v-for="module in modules" :key="module.key" class="col-12 col-sm-6 col-xl-4">
                    <Link :href="module.href" class="text-decoration-none d-block h-100">
                        <div class="card-pub card-pub-interactive h-100 d-flex gap-3 align-items-start">
                            <i :class="`bi bi-${module.icon} fs-3 text-success`"></i>
                            <div>
                                <h5 class="heading-card mb-1">{{ module.label }}</h5>
                                <p class="text-muted-priv small mb-0">{{ module.description }}</p>
                            </div>
                        </div>
                    </Link>
                </div>
            </div>

            <div class="row g-3">
                <div class="col-12 col-lg-5">
                    <PendingWorkList :counters="pendingWork"></PendingWorkList>
                </div>

                <div class="col-12 col-lg-7">
                    <InfoCard title="Mi actividad reciente" icon="clock-history">
                        <template v-if="activityLogHref" #actions>
                            <Link :href="activityLogHref" class="btn btn-sm btn-outline-secondary">Ver todo</Link>
                        </template>

                        <LoadingState v-if="recentActivity === undefined" :rows="3"></LoadingState>

                        <p v-else-if="!recentActivity.length" class="text-muted-priv small mb-0 mt-2">Aún no hay actividad registrada.</p>

                        <ul v-else class="list-unstyled mb-0 mt-2">
                            <li v-for="activity in recentActivity" :key="activity.id" class="d-flex justify-content-between gap-3 py-1 border-bottom small">
                                <span>
                                    {{ eventLabels[activity.event ?? ''] ?? activity.description }}
                                    <strong>{{ activity.subject_type }}</strong>
                                </span>
                                <span class="text-muted-priv text-nowrap">{{ formatDate(activity.created_at) }}</span>
                            </li>
                        </ul>
                    </InfoCard>
                </div>
            </div>
        </template>
    </Layout>
</template>
