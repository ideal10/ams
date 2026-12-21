<script setup lang="ts">
import { ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import Layout from '@/counter/tailwind/layouts/Default.vue';
import PageContainer from '@/counter/tailwind/components/PageContainer.vue';
import ResourceCards from '@/counter/tailwind/components/ResourceCards.vue';
import PropertyCard from '@/counter/tailwind/components/PropertyCard.vue';
import SearchInput from '@/counter/tailwind/components/SearchInput.vue';
import CounterPaginator from '@/counter/tailwind/components/CounterPaginator.vue';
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

const searchSteps = [
    {
        number: '1',
        icon: 'hash',
        title: 'Matrícula inmobiliaria',
        description: 'Es el número único que identifica tu predio en la Oficina de Registro. Lo encuentras en tu certificado de tradición.',
        example: 'Ej: 050-1234567',
    },
    {
        number: '2',
        icon: 'card-text',
        title: 'Cédula catastral',
        description: 'Es el código catastral asignado por el IGAC. Aparece en tus recibos de impuesto predial anteriores.',
        example: 'Ej: 010000010001000',
    },
    {
        number: '3',
        icon: 'geo-alt',
        title: 'Dirección del predio',
        description: 'También puedes buscar escribiendo la dirección exacta del inmueble tal como aparece en tus documentos.',
        example: 'Ej: Calle 10 # 5-32',
    },
];
</script>

<template>
    <Layout :title>
        <PageContainer>
            <div class="tw:mb-6 tw:flex tw:flex-wrap tw:items-center tw:justify-between tw:gap-3">
                <div>
                    <span class="ct-kicker">Impuesto Predial</span>
                    <h1 class="ct-heading tw:mt-1 tw:mb-2">Consulta tu predio</h1>
                    <p class="ct-lead">
                        Encuentra tu predio para revisar avalúos, propietarios y periodos pendientes.
                    </p>
                </div>
                <span class="tw:hidden tw:items-center tw:gap-2 tw:rounded-full tw:border tw:border-emerald-200 tw:bg-emerald-50 tw:px-3 tw:py-1 tw:text-xs tw:font-semibold tw:text-emerald-800 tw:md:inline-flex">
                    <span class="tw:size-2 tw:rounded-full tw:bg-emerald-500"></span>
                    Búsqueda pública
                </span>
            </div>

            <div class="ct-card tw:mb-6">
                <SearchInput
                    id="filter-search"
                    label="Buscar predio"
                    help-text="Busca por matrícula inmobiliaria, cédula catastral o dirección."
                    icon="search"
                    large
                    v-model="filters.search"
                />
            </div>

            <Transition
                mode="out-in"
                enter-active-class="tw:transition-opacity tw:duration-200"
                enter-from-class="tw:opacity-0"
                leave-active-class="tw:transition-opacity tw:duration-150"
                leave-to-class="tw:opacity-0"
            >
                <section v-if="properties === null" class="tw:mb-6">
                    <div class="tw:mb-4 tw:flex tw:items-center tw:gap-3">
                        <span class="tw:inline-flex tw:size-10 tw:items-center tw:justify-center tw:rounded-xl tw:bg-amber-50 tw:text-amber-500">
                            <i class="bi bi-lightbulb-fill"></i>
                        </span>
                        <div>
                            <h2 class="tw:text-lg tw:font-bold tw:text-slate-900">¿Cómo buscar tu predio?</h2>
                            <p class="tw:text-sm tw:text-slate-500">
                                Puedes utilizar cualquiera de estos datos para encontrar tu predio.
                            </p>
                        </div>
                    </div>

                    <div class="tw:grid tw:grid-cols-1 tw:gap-4 tw:md:grid-cols-3">
                        <div v-for="step in searchSteps" :key="step.number" class="ct-card">
                            <div class="tw:mb-3 tw:flex tw:items-center tw:justify-between">
                                <span class="tw:text-2xl tw:font-extrabold tw:text-emerald-200">{{ step.number }}</span>
                                <span class="tw:inline-flex tw:size-9 tw:items-center tw:justify-center tw:rounded-lg tw:bg-emerald-50 tw:text-emerald-700">
                                    <i :class="`bi bi-${step.icon}`"></i>
                                </span>
                            </div>
                            <h3 class="ct-heading-card tw:mb-1">{{ step.title }}</h3>
                            <p class="tw:mb-3 tw:text-sm tw:text-slate-600">{{ step.description }}</p>
                            <span class="tw:inline-flex tw:items-center tw:gap-1 tw:rounded-md tw:bg-slate-50 tw:px-2 tw:py-1 tw:font-mono tw:text-xs tw:text-slate-600">
                                <i class="bi bi-arrow-right-short"></i>
                                {{ step.example }}
                            </span>
                        </div>
                    </div>

                    <div class="tw:mt-4 tw:flex tw:gap-3 tw:rounded-xl tw:border tw:border-sky-200 tw:bg-sky-50 tw:p-4 tw:text-sm tw:text-sky-900">
                        <i class="bi bi-info-circle-fill tw:text-sky-500"></i>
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

                    <CounterPaginator :paginator="properties" class="tw:mt-6" />
                </div>
            </Transition>

            <p class="tw:mt-4 tw:text-center tw:text-xs tw:text-slate-500">
                <i class="bi bi-info-circle tw:mr-1"></i>
                Haz clic sobre un predio para ver su detalle.
            </p>
        </PageContainer>
    </Layout>
</template>
