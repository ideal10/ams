<script setup lang="ts">
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import Layout from '@/counter/tailwind/layouts/Default.vue';
import PageContainer from '@/counter/tailwind/components/PageContainer.vue';
import { useEntity } from '@/shared/composables/useEntity';
import type { CurrentEntity } from '@/shared/types/models/CurrentEntity';
import type { RouteDefinition } from '@/wayfinder';
import { index as propertyTaxIndex } from '@/actions/App/Counter/Http/Controllers/Page/PropertyTaxController';
import { index as legalNotificationsIndex } from '@/actions/App/Counter/Http/Controllers/Page/LegalNotificationController';
import { index as icaTaxIndex, createRegistration as icaTaxRegistration } from '@/actions/App/Counter/Http/Controllers/Page/IcaTax/IcaTaxPortalController';

const props = defineProps<{ icaTaxEnabled?: boolean }>();

const entity = useEntity() as CurrentEntity;
const title = 'Inicio';

type ModuleAction = {
    icon: string;
    label: string;
    href: RouteDefinition<'get'>;
};

type Module = {
    icon: string;
    title: string;
    description: string;
    available: boolean;
    actions?: ModuleAction[];
    upcomingItems?: string[];
};

const modules: Module[] = [
    {
        icon: 'journals',
        title: 'Impuesto Predial',
        description: 'Consulta de predios, estado de cuenta, vigencias y pago electrónico.',
        available: true,
        actions: [
            {
                icon: 'search',
                label: 'Consultar y pagar predios',
                href: propertyTaxIndex(),
            },
            {
                icon: 'envelope-paper',
                label: 'Notificaciones jurídicas',
                href: legalNotificationsIndex(),
            },
        ],
    },
    {
        icon: 'shop',
        title: 'Industria y Comercio',
        description: 'Declaraciones, obligaciones vigentes y pago del impuesto ICA.',
        ...(props.icaTaxEnabled
            ? {
                  available: true,
                  actions: [
                      { icon: 'file-earmark-text', label: 'Declarar y pagar ICA', href: icaTaxIndex() },
                      { icon: 'person-plus', label: 'Solicitar inscripción (RIT)', href: icaTaxRegistration() },
                  ],
              }
            : {
                  available: false,
                  upcomingItems: ['Consulta de declaraciones y obligaciones vigentes.', 'Pago electrónico del impuesto ICA.'],
              }),
    },
    {
        icon: 'car-front',
        title: 'Impuesto Vehicular',
        description: 'Vehículos matriculados, liquidaciones vigentes y pago en línea.',
        available: false,
        upcomingItems: [
            'Consulta de vehículos matriculados y liquidaciones.',
            'Pago electrónico del impuesto vehicular.',
        ],
    },
];

const availableCount = computed(() => modules.filter((m) => m.available).length);

type ContactItem = { icon: string; label: string; value: string; href?: string; external?: boolean };

const contactItems = computed<ContactItem[]>(() => {
    const items: ContactItem[] = [];
    if (entity.settings.address) {
        items.push({ icon: 'geo-alt', label: 'Dirección', value: entity.settings.address });
    }
    if (entity.settings.phone_number) {
        items.push({
            icon: 'telephone',
            label: 'Teléfono',
            value: entity.settings.phone_number,
            href: `tel:${entity.settings.phone_number}`,
        });
    }
    if (entity.settings.email) {
        items.push({
            icon: 'envelope',
            label: 'Correo',
            value: entity.settings.email,
            href: `mailto:${entity.settings.email}`,
        });
    }
    if (entity.settings.website) {
        items.push({
            icon: 'globe',
            label: 'Sitio web',
            value: entity.settings.website,
            href: entity.settings.website,
            external: true,
        });
    }
    return items;
});
</script>

<template>
    <Layout :title>
        <PageContainer>
            <header class="tw:mb-7 tw:flex tw:flex-col tw:gap-6 tw:border-b tw:border-slate-200 tw:pb-5 tw:md:flex-row tw:md:items-start tw:md:justify-between">
                <div>
                    <span class="ct-kicker">Portal de trámites</span>
                    <h1 class="tw:mt-1 tw:text-2xl tw:leading-tight tw:font-bold tw:tracking-tight tw:text-slate-900">
                        {{ entity.settings.entity }} <span class="tw:text-emerald-700">{{ entity.name }}</span>
                    </h1>
                    <div class="tw:mt-2 tw:flex tw:flex-wrap tw:gap-4 tw:text-sm tw:text-slate-500">
                        <span class="tw:inline-flex tw:items-center tw:gap-1.5"><i class="bi bi-geo-alt tw:text-slate-400"></i>{{ entity.settings.department }}</span>
                        <span v-if="entity.settings.identification_number" class="tw:inline-flex tw:items-center tw:gap-1.5">
                            <i class="bi bi-hash tw:text-slate-400"></i>NIT {{ entity.settings.identification_number }}
                        </span>
                    </div>
                </div>
            </header>

            <section class="tw:mb-8">
                <div class="tw:mb-4 tw:flex tw:items-start tw:justify-between tw:gap-4">
                    <div>
                        <h2 class="tw:text-base tw:font-bold tw:text-slate-900">Módulos</h2>
                        <p class="tw:mt-0.5 tw:text-sm tw:text-slate-500">
                            Selecciona un módulo para iniciar una consulta o pago.
                        </p>
                    </div>
                    <span class="tw:self-center tw:rounded-md tw:border tw:border-slate-200 tw:bg-slate-50 tw:px-2.5 tw:py-1 tw:text-xs tw:font-semibold tw:whitespace-nowrap tw:text-slate-500">
                        {{ availableCount }} de {{ modules.length }} disponibles
                    </span>
                </div>

                <div class="tw:grid tw:grid-cols-[repeat(auto-fit,minmax(19rem,1fr))] tw:gap-3">
                    <article
                        v-for="module in modules"
                        :key="module.title"
                        class="tw:flex tw:flex-col tw:rounded-xl tw:border tw:border-slate-200 tw:px-5 tw:pt-4 tw:pb-3.5 tw:transition tw:hover:border-slate-300 tw:hover:shadow-sm"
                        :class="module.available ? 'tw:bg-white' : 'tw:bg-slate-50'"
                    >
                        <header class="tw:mb-2.5 tw:flex tw:items-center tw:gap-3">
                            <span
                                class="tw:inline-flex tw:size-9 tw:shrink-0 tw:items-center tw:justify-center tw:rounded-lg tw:text-base"
                                :class="module.available ? 'tw:bg-emerald-50 tw:text-emerald-700' : 'tw:bg-slate-100 tw:text-slate-500'"
                            >
                                <i :class="`bi bi-${module.icon}`"></i>
                            </span>
                            <h3 class="tw:min-w-0 tw:flex-1 tw:text-[0.95rem] tw:font-semibold" :class="module.available ? 'tw:text-slate-900' : 'tw:text-slate-500'">
                                {{ module.title }}
                            </h3>
                            <span v-if="module.available" class="tw:rounded tw:border tw:border-emerald-200 tw:bg-emerald-50 tw:px-2 tw:py-0.5 tw:text-[0.7rem] tw:font-semibold tw:whitespace-nowrap tw:text-emerald-800">
                                Disponible
                            </span>
                            <span v-else class="tw:rounded tw:border tw:border-slate-200 tw:bg-white tw:px-2 tw:py-0.5 tw:text-[0.7rem] tw:font-semibold tw:whitespace-nowrap tw:text-slate-600">
                                Próximamente
                            </span>
                        </header>

                        <p class="tw:mb-3 tw:text-sm tw:leading-relaxed tw:text-slate-600">{{ module.description }}</p>

                        <div v-if="module.actions?.length" class="tw:mt-auto tw:flex tw:flex-col tw:gap-1 tw:border-t tw:border-slate-100 tw:pt-2">
                            <Link
                                v-for="action in module.actions"
                                :key="action.label"
                                :href="action.href"
                                class="tw:group tw:flex tw:items-center tw:gap-2.5 tw:rounded-lg tw:px-2.5 tw:py-2 tw:text-sm tw:font-medium tw:text-slate-700 tw:transition-colors tw:hover:bg-emerald-50 tw:hover:text-emerald-800"
                            >
                                <i :class="`bi bi-${action.icon}`" class="tw:text-emerald-600"></i>
                                <span class="tw:flex-1">{{ action.label }}</span>
                                <i class="bi bi-chevron-right tw:text-xs tw:text-slate-400 tw:transition tw:group-hover:translate-x-0.5 tw:group-hover:text-emerald-700"></i>
                            </Link>
                        </div>

                        <ul v-else-if="module.upcomingItems?.length" class="tw:mt-auto tw:flex tw:flex-col tw:gap-1 tw:border-t tw:border-slate-100 tw:pt-2">
                            <li v-for="(item, index) in module.upcomingItems" :key="index" class="tw:flex tw:items-start tw:gap-2.5 tw:px-2.5 tw:py-2 tw:text-sm tw:leading-snug tw:text-slate-500">
                                <i class="bi bi-dash tw:mt-0.5 tw:shrink-0 tw:text-slate-400"></i><span>{{ item }}</span>
                            </li>
                        </ul>
                    </article>
                </div>
            </section>

            <section v-if="contactItems.length">
                <div class="tw:mb-4">
                    <h2 class="tw:text-base tw:font-bold tw:text-slate-900">Atención al ciudadano</h2>
                    <p class="tw:mt-0.5 tw:text-sm tw:text-slate-500">
                        Canales oficiales de la entidad para soporte y contacto directo.
                    </p>
                </div>

                <dl class="tw:grid tw:grid-cols-[repeat(auto-fit,minmax(18rem,1fr))] tw:overflow-hidden tw:rounded-xl tw:border tw:border-slate-200 tw:bg-white">
                    <div v-for="item in contactItems" :key="item.label" class="tw:flex tw:flex-col tw:gap-0.5 tw:border-r tw:border-b tw:border-slate-100 tw:px-5 tw:py-3.5">
                        <dt class="tw:inline-flex tw:items-center tw:gap-1.5 tw:text-[0.7rem] tw:font-semibold tw:tracking-wider tw:text-slate-500 tw:uppercase">
                            <i :class="`bi bi-${item.icon}`" class="tw:text-sm tw:text-slate-400"></i>{{ item.label }}
                        </dt>
                        <dd class="tw:text-sm tw:font-medium tw:break-words tw:text-slate-800">
                            <a
                                v-if="item.href && item.external"
                                :href="item.href"
                                target="_blank"
                                rel="noreferrer noopener"
                                class="ct-link"
                            >{{ item.value }}</a>
                            <a v-else-if="item.href" :href="item.href" class="ct-link">{{ item.value }}</a>
                            <span v-else>{{ item.value }}</span>
                        </dd>
                    </div>
                </dl>
            </section>
        </PageContainer>
    </Layout>
</template>
