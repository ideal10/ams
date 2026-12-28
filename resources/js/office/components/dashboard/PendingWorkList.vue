<script setup lang="ts">
import { UiBadge } from '@ideal10/stylebook';
import { Link } from '@inertiajs/vue3';
import InfoCard from '@/office/components/layout/InfoCard.vue';
import LoadingState from '@/office/components/state/LoadingState.vue';
import type { PendingWorkCounter } from '@/office/types/Navigation';

/** Pending-work counters; `counters` is undefined while the deferred prop loads. */
defineProps<{ counters?: PendingWorkCounter[] }>();
</script>

<template>
    <InfoCard title="Pendientes" icon="hourglass-split">
        <LoadingState v-if="counters === undefined" :rows="2"></LoadingState>

        <p v-else-if="!counters.length" class="text-note text-muted">Nada que mostrar con sus permisos.</p>

        <ul v-else class="-mx-1 flex flex-col">
            <li v-for="counter in counters" :key="counter.key">
                <Link
                    :href="counter.href"
                    class="flex items-center justify-between gap-2 rounded-control px-1 py-1 text-copy hover:bg-neutral-soft"
                >
                    <span :class="{ 'text-muted': !counter.count }">{{ counter.label }}</span>
                    <UiBadge
                        pill
                        :tone="counter.count ? 'warning' : 'neutral'"
                        :label="counter.count ?? '—'"
                        :title="counter.count === null ? 'No se pudo calcular' : undefined"
                    ></UiBadge>
                </Link>
            </li>
        </ul>
    </InfoCard>
</template>
