<script setup lang="ts">
import { ref, watch, computed } from 'vue';
import { router } from '@inertiajs/vue3';
import Layout from '@/counter/layouts/Default.vue';
import PageContainer from '@/counter/components/PageContainer.vue';
import ResourceCards from '@/counter/components/ResourceCards.vue';
import SearchInput from '@/counter/components/SearchInput.vue';
import CounterPaginator from '@/counter/components/CounterPaginator.vue';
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
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
                <div>
                    <span class="kicker">Impuesto Predial</span>
                    <h1 class="heading-section mb-2">Notificaciones Jurídicas</h1>
                    <p class="lead-pub mb-0">
                        Consulta y descarga los actos de liquidación oficial del impuesto predial unificado.
                    </p>
                </div>
                <span class="badge-emerald d-none d-md-inline-flex">
                    <span class="dot"></span>
                    Consulta pública
                </span>
            </div>

            <div class="card-pub mb-4">
                <SearchInput
                    id="filter-search"
                    label="Buscar notificación"
                    help-text="Busca por número de factura, cédula catastral, nombre o identificación del propietario."
                    icon="search"
                    large
                    v-model="filters.search"
                />
            </div>

            <div class="card-pub mb-4">
                <label class="field-label">Descarga por lote</label>
                <div class="d-flex flex-wrap align-items-end gap-2">
                    <div>
                        <label for="batch-from" class="form-label small mb-1">Desde factura No.</label>
                        <input id="batch-from" type="number" min="1" class="form-control" v-model.number="batch.from" />
                    </div>
                    <div>
                        <label for="batch-to" class="form-label small mb-1">Hasta factura No.</label>
                        <input id="batch-to" type="number" min="1" class="form-control" v-model.number="batch.to" />
                    </div>
                    <a
                        class="btn btn-emerald"
                        :class="{ disabled: !batchUrl }"
                        :href="batchUrl ?? '#'"
                        target="_blank"
                        rel="noopener"
                    >
                        <i class="bi bi-file-earmark-pdf me-1"></i>
                        Descargar lote
                    </a>
                </div>
                <div class="form-text" style="font-size: 0.75rem;">
                    Descarga en un solo archivo las notificaciones de un rango consecutivo de facturas.
                </div>
            </div>

            <ResourceCards
                :items="notifications.data"
                empty-message="No encontramos notificaciones con esa búsqueda. Intenta con otros datos."
            >
                <template #default="{ item: notification }">
                    <div class="card-pub d-flex flex-wrap align-items-center justify-content-between gap-3">
                        <div>
                            <div class="fw-semibold">
                                Factura No. {{ notification.consecutive }}
                                <span v-if="notification.years?.length" class="text-muted-pub small">
                                    — Vigencias {{ notification.years.join(', ') }}
                                </span>
                            </div>
                            <div class="text-muted-pub small">
                                {{ notification.owner?.name ?? '—' }}
                                <template v-if="notification.owner?.identification_number">
                                    ({{ notification.owner.identification_number }})
                                </template>
                            </div>
                            <div class="text-muted-pub small">
                                {{ notification.cadastral_code }}
                                <template v-if="notification.address"> — {{ notification.address }}</template>
                            </div>
                        </div>
                        <a
                            class="btn btn-emerald-outline"
                            :href="download({ invoice: notification.id }).url"
                            target="_blank"
                            rel="noopener"
                        >
                            <i class="bi bi-file-earmark-pdf me-1"></i>
                            Descargar
                        </a>
                    </div>
                </template>
            </ResourceCards>

            <CounterPaginator :paginator="notifications" class="mt-4" />
        </PageContainer>
    </Layout>
</template>
