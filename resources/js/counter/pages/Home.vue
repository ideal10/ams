<script setup lang="ts">
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import Layout from '@/counter/layouts/Default.vue';
import PageContainer from '@/counter/components/PageContainer.vue';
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
            <header class="console-header">
                <div class="console-header__ident">
                    <span class="console-eyebrow">Portal de trámites</span>
                    <h1 class="console-title">
                        {{ entity.settings.entity }} <span class="console-title__accent">{{ entity.name }}</span>
                    </h1>
                    <div class="console-meta">
                        <span><i class="bi bi-geo-alt"></i>{{ entity.settings.department }}</span>
                        <span v-if="entity.settings.identification_number">
                            <i class="bi bi-hash"></i>NIT {{ entity.settings.identification_number }}
                        </span>
                    </div>
                </div>
            </header>

            <section class="console-section">
                <div class="console-section__head">
                    <div>
                        <h2 class="console-section__title">Módulos</h2>
                        <p class="console-section__lead">
                            Selecciona un módulo para iniciar una consulta o pago.
                        </p>
                    </div>
                    <span class="console-counter">
                        {{ availableCount }} de {{ modules.length }} disponibles
                    </span>
                </div>

                <div class="module-grid">
                    <article
                        v-for="module in modules"
                        class="module"
                        :class="{ 'module--muted': !module.available }"
                    >
                        <header class="module__head">
                            <span class="module__icon">
                                <i :class="`bi bi-${module.icon}`"></i>
                            </span>
                            <div class="module__ident">
                                <h3 class="module__title">{{ module.title }}</h3>
                            </div>
                            <span v-if="module.available" class="module__status module__status--on">
                                Disponible
                            </span>
                            <span v-else class="module__status module__status--off">
                                Próximamente
                            </span>
                        </header>

                        <p class="module__desc">{{ module.description }}</p>

                        <div v-if="module.actions?.length" class="module__actions">
                            <Link
                                v-for="action in module.actions"
                                :key="action.label"
                                :href="action.href"
                                class="module-action"
                            >
                                <i :class="`bi bi-${action.icon}`"></i>
                                <span>{{ action.label }}</span>
                                <i class="bi bi-chevron-right module-action__arrow"></i>
                            </Link>
                        </div>

                        <ul v-else-if="module.upcomingItems?.length" class="module__pending">
                            <li v-for="(item, index) in module.upcomingItems" :key="index">
                                <i class="bi bi-dash"></i><span>{{ item }}</span>
                            </li>
                        </ul>
                    </article>
                </div>
            </section>

            <section v-if="contactItems.length" class="console-section">
                <div class="console-section__head">
                    <div>
                        <h2 class="console-section__title">Atención al ciudadano</h2>
                        <p class="console-section__lead">
                            Canales oficiales de la entidad para soporte y contacto directo.
                        </p>
                    </div>
                </div>

                <dl class="contact-grid">
                    <div v-for="item in contactItems" :key="item.label" class="contact-row">
                        <dt>
                            <i :class="`bi bi-${item.icon}`"></i>{{ item.label }}
                        </dt>
                        <dd>
                            <a
                                v-if="item.href && item.external"
                                :href="item.href"
                                target="_blank"
                                rel="noreferrer noopener"
                            >{{ item.value }}</a>
                            <a v-else-if="item.href" :href="item.href">{{ item.value }}</a>
                            <span v-else>{{ item.value }}</span>
                        </dd>
                    </div>
                </dl>
            </section>
        </PageContainer>
    </Layout>
</template>

<style scoped lang="scss">
.console-header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 1.5rem;
    padding-bottom: 1.25rem;
    margin-bottom: 1.75rem;
    border-bottom: 1px solid var(--pub-border);
}

.console-eyebrow {
    display: inline-block;
    font-size: 0.7rem;
    font-weight: 600;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: var(--pub-slate-500);
    margin-bottom: 0.35rem;
}

.console-title {
    font-size: 1.5rem;
    font-weight: 700;
    letter-spacing: -0.015em;
    line-height: 1.25;
    color: var(--pub-slate-900);
    margin: 0;
}

.console-title__accent {
    color: var(--pub-emerald-700);
    font-weight: 700;
}

.console-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 1rem;
    margin-top: 0.55rem;
    font-size: 0.8125rem;
    color: var(--pub-slate-500);

    span {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
    }

    i {
        color: var(--pub-slate-400);
    }
}

.console-section {
    margin-bottom: 2rem;

    &:last-child {
        margin-bottom: 0;
    }
}

.console-section__head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 1rem;
    margin-bottom: 1rem;
}

.console-section__title {
    font-size: 1rem;
    font-weight: 700;
    color: var(--pub-slate-900);
    margin: 0;
}

.console-section__lead {
    font-size: 0.8125rem;
    color: var(--pub-slate-500);
    margin: 0.15rem 0 0;
}

.console-counter {
    font-size: 0.75rem;
    font-weight: 600;
    color: var(--pub-slate-500);
    background: var(--pub-slate-50);
    border: 1px solid var(--pub-border);
    border-radius: 6px;
    padding: 0.25rem 0.6rem;
    white-space: nowrap;
    align-self: center;
}

.module-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(19rem, 1fr));
    gap: 0.75rem;
}

.module {
    display: flex;
    flex-direction: column;
    background: var(--pub-surface);
    border: 1px solid var(--pub-border);
    border-radius: 10px;
    padding: 1rem 1.1rem 0.85rem;
    transition: border-color 0.15s ease, box-shadow 0.15s ease;

    &:hover {
        border-color: var(--pub-slate-300);
        box-shadow: var(--pub-shadow-sm);
    }

    &.module--muted {
        background: var(--pub-slate-50);

        .module__icon {
            background: var(--pub-slate-100);
            color: var(--pub-slate-500);
        }

        .module__code,
        .module__title {
            color: var(--pub-slate-500);
        }
    }
}

.module__head {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    margin-bottom: 0.6rem;
}

.module__icon {
    width: 2.1rem;
    height: 2.1rem;
    border-radius: 6px;
    background: var(--pub-emerald-50);
    color: var(--pub-emerald-700);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 1rem;
    flex-shrink: 0;
}

.module__ident {
    display: flex;
    flex-direction: column;
    min-width: 0;
    flex: 1;
}

.module__code {
    font-size: 0.68rem;
    font-weight: 700;
    letter-spacing: 0.1em;
    color: var(--pub-slate-400);
    line-height: 1;
}

.module__title {
    font-size: 0.95rem;
    font-weight: 600;
    color: var(--pub-slate-900);
    margin: 0.2rem 0 0;
    line-height: 1.2;
}

.module__status {
    font-size: 0.7rem;
    font-weight: 600;
    letter-spacing: 0.02em;
    padding: 0.15rem 0.5rem;
    border-radius: 4px;
    white-space: nowrap;

    &.module__status--on {
        color: var(--pub-emerald-800);
        background: var(--pub-emerald-50);
        border: 1px solid var(--pub-emerald-200);
    }

    &.module__status--off {
        color: var(--pub-slate-600);
        background: var(--pub-surface);
        border: 1px solid var(--pub-border);
    }
}

.module__desc {
    font-size: 0.8125rem;
    line-height: 1.5;
    color: var(--pub-slate-600);
    margin: 0 0 0.75rem;
}

.module__actions {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
    margin-top: auto;
    border-top: 1px solid var(--pub-slate-100);
    padding-top: 0.5rem;
}

.module-action {
    display: flex;
    align-items: center;
    gap: 0.55rem;
    padding: 0.45rem 0.55rem;
    border-radius: 6px;
    font-size: 0.85rem;
    font-weight: 500;
    color: var(--pub-slate-700);
    text-decoration: none;
    transition: background-color 0.12s ease, color 0.12s ease;

    > span {
        flex: 1;
    }

    > i:first-child {
        color: var(--pub-emerald-600);
        font-size: 0.95rem;
    }

    &:hover {
        background: var(--pub-emerald-50);
        color: var(--pub-emerald-800);
        text-decoration: none;

        .module-action__arrow {
            color: var(--pub-emerald-700);
            transform: translateX(2px);
        }
    }
}

.module-action__arrow {
    font-size: 0.75rem;
    color: var(--pub-slate-400);
    transition: transform 0.12s ease, color 0.12s ease;
}

.module__pending {
    list-style: none;
    margin: auto 0 0;
    padding: 0.5rem 0 0;
    border-top: 1px solid var(--pub-slate-100);
    display: flex;
    flex-direction: column;
    gap: 0.25rem;

    li {
        display: flex;
        align-items: flex-start;
        gap: 0.55rem;
        padding: 0.45rem 0.55rem;
        font-size: 0.85rem;
        line-height: 1.4;
        color: var(--pub-slate-500);

        i {
            color: var(--pub-slate-400);
            flex-shrink: 0;
            margin-top: 0.2rem;
        }
    }
}

.contact-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(18rem, 1fr));
    gap: 0;
    margin: 0;
    background: var(--pub-surface);
    border: 1px solid var(--pub-border);
    border-radius: 10px;
    overflow: hidden;
}

.contact-row {
    display: flex;
    flex-direction: column;
    gap: 0.15rem;
    padding: 0.85rem 1.1rem;
    border-right: 1px solid var(--pub-slate-100);
    border-bottom: 1px solid var(--pub-slate-100);

    dt {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        font-size: 0.7rem;
        font-weight: 600;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: var(--pub-slate-500);
        margin: 0;

        i {
            color: var(--pub-slate-400);
            font-size: 0.85rem;
        }
    }

    dd {
        font-size: 0.875rem;
        font-weight: 500;
        color: var(--pub-slate-800);
        margin: 0;
        word-break: break-word;

        a {
            color: var(--pub-emerald-700);
        }
    }
}

@media (max-width: 767.98px) {
    .console-header {
        flex-direction: column;
    }
}
</style>
