<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import InfoCard from '@/private/components/layout/InfoCard.vue';
import LoadingState from '@/private/components/state/LoadingState.vue';
import type { PendingWorkCounter } from '@/private/types/Navigation';

/** Pending-work counters; `counters` is undefined while the deferred prop loads. */
defineProps<{ counters?: PendingWorkCounter[] }>();
</script>

<template>
    <InfoCard title="Pendientes" icon="hourglass-split">
        <LoadingState v-if="counters === undefined" :rows="2"></LoadingState>

        <p v-else-if="!counters.length" class="text-muted-priv small mb-0 mt-2">Nada que mostrar con sus permisos.</p>

        <div v-else class="list-group list-group-flush mt-2">
            <Link
                v-for="counter in counters"
                :key="counter.key"
                :href="counter.href"
                class="list-group-item list-group-item-action d-flex justify-content-between align-items-center px-1"
            >
                <span :class="{ 'text-muted-priv': !counter.count }">{{ counter.label }}</span>
                <span
                    class="badge rounded-pill"
                    :class="counter.count ? 'text-bg-warning' : 'text-bg-light'"
                    :title="counter.count === null ? 'No se pudo calcular' : undefined"
                >{{ counter.count ?? '—' }}</span>
            </Link>
        </div>
    </InfoCard>
</template>
