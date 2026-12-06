<script setup lang="ts">
import { ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import Layout from '@/counter/layouts/Default.vue';
import PageContainer from '@/counter/components/PageContainer.vue';
import ResourceCards from '@/counter/components/ResourceCards.vue';
import PropertyCard from '@/counter/components/PropertyCard.vue';
import SearchInput from '@/counter/components/SearchInput.vue';
import CounterPaginator from '@/counter/components/CounterPaginator.vue';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { CounterProperty } from '@/counter/types/CounterProperty';

const title = 'Búsqueda Predial';

defineProps<{
    properties: LengthAwarePaginator<CounterProperty> | null,
}>();

const params = new URLSearchParams(window.location.search);

const filters = ref({
    search: params.get('search') ?? null,
});

watch(filters, (filters) => {
    router.reload({ data: { ...filters, page: null } });
}, { deep: true });
</script>

<template>
    <Layout :title>
        <PageContainer>
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
                <div>
                    <span class="kicker">Impuesto Predial</span>
                    <h1 class="heading-section mb-2">Consulta tu predio</h1>
                    <p class="lead-pub mb-0">
                        Encuentra tu predio para revisar avalúos, propietarios y periodos pendientes.
                    </p>
                </div>
                <span class="badge-emerald d-none d-md-inline-flex">
                    <span class="dot"></span>
                    Búsqueda pública
                </span>
            </div>

            <div class="card-pub mb-4">
                <SearchInput
                    id="filter-search"
                    label="Buscar predio"
                    help-text="Busca por matrícula inmobiliaria, cédula catastral o dirección."
                    icon="search"
                    large
                    v-model="filters.search"
                />
            </div>

            <Transition name="tutorial-fade" mode="out-in">
                <section v-if="properties === null" class="mb-4">
                    <div class="tutorial-header">
                        <span class="tutorial-header-icon">
                            <i class="bi bi-lightbulb-fill"></i>
                        </span>
                        <div>
                            <h2 class="heading-section">¿Cómo buscar tu predio?</h2>
                            <p class="text-muted-pub mb-0" style="font-size: 0.8125rem;">
                                Puedes utilizar cualquiera de estos datos para encontrar tu predio.
                            </p>
                        </div>
                    </div>

                    <div class="tutorial-steps">
                        <div class="tutorial-step">
                            <div class="tutorial-step-head">
                                <span class="tutorial-step-number">1</span>
                                <span class="tutorial-step-icon">
                                    <i class="bi bi-hash"></i>
                                </span>
                            </div>
                            <h3 class="tutorial-step-title">Matrícula inmobiliaria</h3>
                            <p class="tutorial-step-desc">
                                Es el número único que identifica tu predio en la Oficina de Registro. Lo encuentras en tu certificado de tradición.
                            </p>
                            <span class="tutorial-step-example">
                                <i class="bi bi-arrow-right-short"></i>
                                Ej: 050-1234567
                            </span>
                        </div>

                        <div class="tutorial-step">
                            <div class="tutorial-step-head">
                                <span class="tutorial-step-number">2</span>
                                <span class="tutorial-step-icon">
                                    <i class="bi bi-card-text"></i>
                                </span>
                            </div>
                            <h3 class="tutorial-step-title">Cédula catastral</h3>
                            <p class="tutorial-step-desc">
                                Es el código catastral asignado por el IGAC. Aparece en tus recibos de impuesto predial anteriores.
                            </p>
                            <span class="tutorial-step-example">
                                <i class="bi bi-arrow-right-short"></i>
                                Ej: 010000010001000
                            </span>
                        </div>

                        <div class="tutorial-step">
                            <div class="tutorial-step-head">
                                <span class="tutorial-step-number">3</span>
                                <span class="tutorial-step-icon">
                                    <i class="bi bi-geo-alt"></i>
                                </span>
                            </div>
                            <h3 class="tutorial-step-title">Dirección del predio</h3>
                            <p class="tutorial-step-desc">
                                También puedes buscar escribiendo la dirección exacta del inmueble tal como aparece en tus documentos.
                            </p>
                            <span class="tutorial-step-example">
                                <i class="bi bi-arrow-right-short"></i>
                                Ej: Calle 10 # 5-32
                            </span>
                        </div>
                    </div>

                    <div class="tutorial-tip">
                        <i class="bi bi-info-circle-fill"></i>
                        <div>
                            <strong>Tip:</strong>
                            Si no tienes ninguno de estos datos a la mano, prueba buscando por el nombre de la vía o el barrio. Los resultados aparecerán automáticamente mientras escribes.
                        </div>
                    </div>
                </section>

                <div v-else>
                    <ResourceCards
                        :items="properties.data"
                        empty-message="No encontramos predios con esa búsqueda. Intenta con otros datos."
                    >
                        <template #default="{ item: property }">
                            <PropertyCard :property />
                        </template>
                    </ResourceCards>

                    <CounterPaginator :paginator="properties" class="mt-4" />
                </div>
            </Transition>

            <p class="text-muted-pub small text-center mt-3 mb-0">
                <i class="bi bi-info-circle me-1"></i>
                Haz clic sobre un predio para ver su detalle.
            </p>
        </PageContainer>
    </Layout>
</template>
