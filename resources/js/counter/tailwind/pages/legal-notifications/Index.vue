<script setup lang="ts">
import { ref, watch, computed } from 'vue';
import { router } from '@inertiajs/vue3';
import Layout from '@/counter/tailwind/layouts/Default.vue';
import PageContainer from '@/counter/tailwind/components/PageContainer.vue';
import ResourceCards from '@/counter/tailwind/components/ResourceCards.vue';
import SearchInput from '@/counter/tailwind/components/SearchInput.vue';
import CounterPaginator from '@/counter/tailwind/components/CounterPaginator.vue';
import { download, downloadBatch } from '@/actions/App/Counter/Http/Controllers/Page/LegalNotificationController';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';

interface LegalNotification {
    id: string;
    consecutive: number;
    years: number[] | null;
    created_at: string | null;
    cadastral_code: string | null;
    address: string | null;
    owner: { name?: string; identification_number?: string } | null;
}

const title = 'Notificaciones Jurídicas';

defineProps<{
    notifications: LengthAwarePaginator<LegalNotification>,
}>();

const params = new URLSearchParams(window.location.search);

const filters = ref({
    search: params.get('search') ?? null,
});

watch(filters, (filters) => {
    router.reload({ data: { ...filters, page: null } });
}, { deep: true });

const batch = ref({ from: null as number | null, to: null as number | null });

const batchUrl = computed(() => {
    if (!batch.value.from || !batch.value.to) {
        return null;
    }

    return downloadBatch({ query: { from: batch.value.from, to: batch.value.to } }).url;
});
</script>

<template>
    <Layout :title>
        <PageContainer>
            <div class="tw:mb-6 tw:flex tw:flex-wrap tw:items-center tw:justify-between tw:gap-3">
                <div>
                    <span class="ct-kicker">Impuesto Predial</span>
                    <h1 class="ct-heading tw:mt-1 tw:mb-2">Notificaciones Jurídicas</h1>
                    <p class="ct-lead">
                        Consulta y descarga los actos de liquidación oficial del impuesto predial unificado.
                    </p>
                </div>
                <span class="tw:hidden tw:items-center tw:gap-2 tw:rounded-full tw:border tw:border-emerald-200 tw:bg-emerald-50 tw:px-3 tw:py-1 tw:text-xs tw:font-semibold tw:text-emerald-800 tw:md:inline-flex">
                    <span class="tw:size-2 tw:rounded-full tw:bg-emerald-500"></span>
                    Consulta pública
                </span>
            </div>

            <div class="ct-card tw:mb-4">
                <SearchInput
                    id="filter-search"
                    label="Buscar notificación"
                    help-text="Busca por número de factura, cédula catastral, nombre o identificación del propietario."
                    icon="search"
                    large
                    v-model="filters.search"
                />
            </div>

            <div class="ct-card tw:mb-6">
                <span class="ct-label">Descarga por lote</span>
                <div class="tw:flex tw:flex-wrap tw:items-end tw:gap-2">
                    <div>
                        <label for="batch-from" class="tw:mb-1 tw:block tw:text-xs tw:text-slate-600">Desde factura No.</label>
                        <input id="batch-from" v-model.number="batch.from" type="number" min="1" class="ct-input" />
                    </div>
                    <div>
                        <label for="batch-to" class="tw:mb-1 tw:block tw:text-xs tw:text-slate-600">Hasta factura No.</label>
                        <input id="batch-to" v-model.number="batch.to" type="number" min="1" class="ct-input" />
                    </div>
                    <a
                        class="ct-btn ct-btn-primary"
                        :class="{ 'tw:pointer-events-none tw:opacity-60': !batchUrl }"
                        :aria-disabled="!batchUrl"
                        :href="batchUrl ?? '#'"
                        target="_blank"
                        rel="noopener"
                    >
                        <i class="bi bi-file-earmark-pdf"></i>
                        Descargar lote
                    </a>
                </div>
                <p class="ct-help">
                    Descarga en un solo archivo las notificaciones de un rango consecutivo de facturas.
                </p>
            </div>

            <ResourceCards
                :items="notifications.data"
                empty-message="No encontramos notificaciones con esa búsqueda. Intenta con otros datos."
            >
                <template #default="{ item: notification }">
                    <div class="ct-card tw:flex tw:h-full tw:flex-wrap tw:items-center tw:justify-between tw:gap-3">
                        <div class="tw:min-w-0">
                            <div class="tw:font-semibold">
                                Factura No. {{ notification.consecutive }}
                                <span v-if="notification.years?.length" class="tw:text-sm tw:font-normal tw:text-slate-500">
                                    — Vigencias {{ notification.years.join(', ') }}
                                </span>
                            </div>
                            <div class="tw:text-sm tw:text-slate-500">
                                {{ notification.owner?.name ?? '—' }}
                                <template v-if="notification.owner?.identification_number">
                                    ({{ notification.owner.identification_number }})
                                </template>
                            </div>
                            <div class="tw:text-sm tw:text-slate-500">
                                {{ notification.cadastral_code }}
                                <template v-if="notification.address"> — {{ notification.address }}</template>
                            </div>
                        </div>
                        <a
                            class="ct-btn ct-btn-outline"
                            :href="download({ invoice: notification.id }).url"
                            target="_blank"
                            rel="noopener"
                        >
                            <i class="bi bi-file-earmark-pdf"></i>
                            Descargar
                        </a>
                    </div>
                </template>
            </ResourceCards>

            <CounterPaginator :paginator="notifications" class="tw:mt-6" />
        </PageContainer>
    </Layout>
</template>
