<script setup lang="ts">
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import { index as dashboard } from '@/actions/App/Http/Controllers/DashboardController';
import { useAppName } from '@/shared/composables/useAppName';
import { useFlashMessages } from '@/shared/composables/useFlashMessages';
import FlashMessages from '@/shared/components/FlashMessages.vue';
import Copyright from '@/shared/components/Copyright.vue';
import BrandBar from '@/counter/components/BrandBar.vue';
import type { DirectoryEntry } from '@/welcome/types/DirectoryEntry';

const appName = useAppName();
const flash = useFlashMessages();
const hasFlash = computed(() => Boolean(flash.error || flash.warning || flash.success || flash.info));

const props = defineProps<{ entities: DirectoryEntry[] }>();

const sortedEntities = computed<DirectoryEntry[]>(() =>
    [...props.entities].sort((a, b) => a.name.localeCompare(b.name, 'es'))
);

function initialOf(name: string): string {
    return (name?.trim()?.[0] ?? '?').toUpperCase();
}
</script>

<template>
    <Head :title="appName"></Head>

    <div id="ams-welcome" class="d-flex flex-column">
        <BrandBar :title="appName" subtitle="Plataforma central" initial="A" :sticky="false" />

        <main class="flex-grow-1 welcome-main">
            <div v-if="hasFlash" class="container pt-4">
                <FlashMessages></FlashMessages>
            </div>

            <div class="split">
                <aside class="split__aside">
                    <div class="split__aside-inner">
                        <span class="split__eyebrow">Plataforma AMS</span>
                        <h1 class="split__title">
                            Gestión financiera pública<br />
                            <em class="split__title-em">multi-entidad.</em>
                        </h1>
                        <p class="split__lead">
                            AMS centraliza la operación tributaria y de tesorería de las entidades vinculadas
                            bajo una misma consola administrativa.
                        </p>

                        <dl class="split__facts">
                            <div>
                                <dt>Entidades vinculadas</dt>
                                <dd>{{ entities.length.toString().padStart(2, '0') }}</dd>
                            </div>
                        </dl>
                    </div>
                </aside>

                <section class="split__content">
                    <header class="split__content-head">
                        <div>
                            <span class="split__section-kicker">
                                <span class="split__section-kicker-dot"></span>
                                Portales
                            </span>
                            <h2 class="split__section-title">Selecciona una entidad</h2>
                        </div>
                    </header>

                    <div v-if="entities.length === 0" class="entity-empty">
                        <div class="entity-empty__ring">
                            <i class="bi bi-buildings"></i>
                        </div>
                        <p class="entity-empty__title">Sin entidades configuradas</p>
                        <p class="entity-empty__desc">
                            Cuando se registre una entidad en esta instancia aparecerá listada aquí.
                        </p>
                    </div>

                    <ul v-else class="entity-list">
                        <li v-for="entity in sortedEntities" :key="entity.slug">
                            <component :is="entity.counter_href ? 'a' : 'div'" :href="entity.counter_href ?? undefined" class="entity-row">
                                <span class="entity-row__logo">
                                    <img
                                        v-if="entity.logo"
                                        :src="entity.logo"
                                        :alt="entity.name"
                                        loading="lazy"
                                    />
                                    <template v-else>{{ initialOf(entity.name) }}</template>
                                </span>
                                <div class="entity-row__ident">
                                    <span class="entity-row__name">{{ entity.name }}</span>
                                    <span v-if="entity.description" class="entity-row__entity">
                                        {{ entity.description }}
                                    </span>
                                </div>
                                <span v-if="entity.counter_href" class="entity-row__go" aria-hidden="true">
                                    <i class="bi bi-arrow-right-short"></i>
                                </span>
                            </component>
                            <a v-if="entity.office_href" :href="entity.office_href" class="entity-row__office">
                                <i class="bi bi-briefcase me-1"></i>
                                Acceso funcionarios
                            </a>
                        </li>
                    </ul>
                </section>
            </div>
        </main>

        <footer class="welcome-footer">
            <div class="container d-flex flex-wrap justify-content-between align-items-center gap-2 py-3">
                <span class="welcome-footer-text"><Copyright></Copyright></span>
                <!-- A full page load: the Admin is another bundle. -->
                <a :href="dashboard().url" class="welcome-footer-link">
                    <i class="bi bi-shield-lock me-1"></i>
                    Acceso administrativo
                </a>
            </div>
        </footer>
    </div>
</template>

<style lang="scss">
@import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap');

#ams-welcome {
    --ams-emerald-50:  #ecfdf5;
    --ams-emerald-100: #d1fae5;
    --ams-emerald-200: #a7f3d0;
    --ams-emerald-400: #34d399;
    --ams-emerald-500: #10b981;
    --ams-emerald-600: #059669;
    --ams-emerald-700: #047857;
    --ams-emerald-800: #065f46;

    --ams-slate-50:  #f8fafc;
    --ams-slate-100: #f1f5f9;
    --ams-slate-200: #e2e8f0;
    --ams-slate-300: #cbd5e1;
    --ams-slate-400: #94a3b8;
    --ams-slate-500: #64748b;
    --ams-slate-600: #475569;
    --ams-slate-700: #334155;
    --ams-slate-800: #1e293b;
    --ams-slate-900: #0f172a;

    --ams-border: #e2e8f0;

    width: 100%;
    height: 100dvh;
    overflow: hidden;
    background-color: var(--ams-slate-50);
    color: var(--ams-slate-800);
    font-family: 'Inter', system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
    font-size: 15px;

    h1, h2, h3, h4, h5, h6 {
        color: var(--ams-slate-900);
    }

    .welcome-main {
        display: flex;
        flex-direction: column;
        flex: 1 1 auto;
        min-height: 0;

        @media (max-width: 991.98px) {
            overflow-y: auto;
        }
    }

    // Layout partido — aside editorial + lista
    .split {
        display: grid;
        grid-template-columns: minmax(0, 5fr) minmax(0, 7fr);
        border-top: 1px solid var(--ams-border);
        flex: 1 1 auto;
        min-height: 0;

        @media (max-width: 991.98px) {
            grid-template-columns: 1fr;
            flex: 0 0 auto;
        }
    }

    // Columna izquierda: contexto + branding, con lavado esmeralda
    .split__aside {
        background:
            radial-gradient(48rem 26rem at 18% 100%, rgba(16, 185, 129, 0.18), transparent 65%),
            radial-gradient(38rem 22rem at 90% 0%, rgba(4, 120, 87, 0.10), transparent 60%),
            linear-gradient(180deg, var(--ams-emerald-50) 0%, #ecfdf5 100%);
        border-right: 1px solid var(--ams-emerald-100);
        padding: 3.5rem 3rem;
        display: flex;
        align-items: flex-start;
        position: relative;
        overflow: hidden;

        &::after {
            content: '';
            position: absolute;
            inset: 0;
            background-image:
                linear-gradient(rgba(4, 120, 87, 0.05) 1px, transparent 1px),
                linear-gradient(90deg, rgba(4, 120, 87, 0.05) 1px, transparent 1px);
            background-size: 32px 32px;
            mask-image: radial-gradient(closest-side at 30% 40%, black 0%, transparent 85%);
            pointer-events: none;
        }

        &::before {
            content: '';
            position: absolute;
            top: 3.5rem;
            left: 0;
            width: 4px;
            height: 3.5rem;
            background: linear-gradient(180deg, var(--ams-emerald-500), var(--ams-emerald-700));
            border-radius: 0 2px 2px 0;
            z-index: 1;
        }

        @media (max-width: 991.98px) {
            border-right: none;
            border-bottom: 1px solid var(--ams-emerald-100);
            padding: 2.5rem 1.5rem;

            &::before {
                top: 2.5rem;
                height: 2.5rem;
            }
        }
    }


    .split__aside-inner {
        max-width: 30rem;
        width: 100%;
        position: relative;
        z-index: 1;
    }

    .split__eyebrow {
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        font-size: 0.72rem;
        font-weight: 700;
        letter-spacing: 0.14em;
        text-transform: uppercase;
        color: var(--ams-emerald-800);
        background: rgba(255, 255, 255, 0.7);
        border: 1px solid var(--ams-emerald-200);
        padding: 0.3rem 0.75rem;
        border-radius: 999px;
        margin-bottom: 1rem;
        backdrop-filter: saturate(140%) blur(6px);
    }

    .split__title {
        font-size: clamp(1.75rem, 2.6vw + 0.5rem, 2.4rem);
        font-weight: 700;
        line-height: 1.15;
        letter-spacing: -0.025em;
        color: var(--ams-slate-900);
        margin: 0 0 1.15rem;
    }

    .split__title-em {
        font-style: italic;
        font-weight: 500;
        color: var(--ams-slate-500);
    }

    .split__lead {
        font-size: 1rem;
        line-height: 1.6;
        color: var(--ams-slate-600);
        margin: 0 0 2rem;
    }

    .split__facts {
        display: flex;
        margin: 0 0 2rem;
        border-top: 1px solid var(--ams-emerald-100);
        border-bottom: 1px solid var(--ams-emerald-100);

        > div {
            padding: 1rem 0;
            display: flex;
            align-items: baseline;
            gap: 0.85rem;
            flex: 1;
        }

        dt {
            font-size: 0.7rem;
            font-weight: 600;
            letter-spacing: 0.1em;
            text-transform: uppercase;
            color: var(--ams-emerald-800);
            margin: 0;
            order: 2;
        }

        dd {
            font-size: 1.75rem;
            font-weight: 800;
            color: var(--ams-emerald-700);
            letter-spacing: -0.02em;
            line-height: 1;
            margin: 0;
            font-variant-numeric: tabular-nums;
            order: 1;
        }
    }

    .split__footnote {
        display: flex;
        gap: 0.55rem;
        font-size: 0.82rem;
        line-height: 1.55;
        color: var(--ams-slate-500);

        i {
            color: var(--ams-emerald-600);
            font-size: 1rem;
            flex-shrink: 0;
            margin-top: 0.1rem;
        }
    }

    // Columna derecha: lista de entidades agrupada
    .split__content {
        padding: 3.5rem 3rem;
        background: #ffffff;
        display: flex;
        flex-direction: column;
        gap: 1.5rem;
        box-shadow: inset 1px 0 0 var(--ams-slate-100);
        min-height: 0;

        @media (min-width: 992px) {
            overflow: hidden;
        }

        @media (max-width: 991.98px) {
            padding: 2.5rem 1.5rem;
            box-shadow: none;
        }
    }

    .split__content-head {
        display: flex;
        justify-content: space-between;
        align-items: flex-end;
        gap: 1rem;
    }

    .split__section-kicker {
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        font-size: 0.72rem;
        font-weight: 600;
        letter-spacing: 0.1em;
        text-transform: uppercase;
        color: var(--ams-slate-500);
    }

    .split__section-kicker-dot {
        width: 0.4rem;
        height: 0.4rem;
        border-radius: 999px;
        background: var(--ams-emerald-500);
        box-shadow: 0 0 0 3px var(--ams-emerald-100);
    }

    .split__section-title {
        font-size: 1.35rem;
        font-weight: 700;
        letter-spacing: -0.015em;
        color: var(--ams-slate-900);
        margin: 0.35rem 0 0;
    }

    .entity-list {
        list-style: none;
        margin: 0;
        padding: 0;
        display: flex;
        flex-direction: column;

        @media (min-width: 992px) {
            flex: 1 1 auto;
            min-height: 0;
            overflow-y: auto;
            margin-right: -0.5rem;
            padding-right: 0.5rem;
            scrollbar-gutter: stable;
        }
    }

    .entity-row {
        display: grid;
        grid-template-columns: auto minmax(0, 1fr) auto;
        align-items: center;
        gap: 1rem;
        padding: 0.85rem 0.75rem;
        border-radius: 8px;
        color: var(--ams-slate-800);
        text-decoration: none;
        transition: background 0.12s ease, box-shadow 0.12s ease;

        + .entity-row {
            border-top: 1px solid var(--ams-slate-100);
        }

        &:hover {
            text-decoration: none;
            background: var(--ams-emerald-50);
            box-shadow: inset 3px 0 0 var(--ams-emerald-600);

            .entity-row__logo {
                border-color: var(--ams-emerald-400);
                background: #ffffff;
            }

            .entity-row__name {
                color: var(--ams-emerald-800);
            }

            .entity-row__go {
                color: var(--ams-emerald-700);
                transform: translateX(4px);
            }
        }
    }

    .entity-row__logo {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 2.75rem;
        height: 2.75rem;
        border-radius: 8px;
        background: #ffffff;
        border: 1px solid var(--ams-border);
        color: var(--ams-slate-700);
        font-weight: 700;
        font-size: 1.05rem;
        letter-spacing: 0.02em;
        flex-shrink: 0;
        overflow: hidden;
        transition: border-color 0.12s ease;

        img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            padding: 3px;
        }
    }

    .entity-row__ident {
        display: flex;
        flex-direction: column;
        gap: 0.15rem;
        min-width: 0;
    }

    .entity-row__name {
        font-size: 0.98rem;
        font-weight: 700;
        line-height: 1.25;
        color: var(--ams-slate-900);
        letter-spacing: -0.005em;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        transition: color 0.12s ease;
    }

    .entity-row__entity {
        font-size: 0.8rem;
        color: var(--ams-slate-500);
        font-weight: 500;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .entity-row__go {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 1.75rem;
        height: 1.75rem;
        color: var(--ams-slate-400);
        font-size: 1.35rem;
        transition: color 0.12s ease, transform 0.12s ease;
    }

    // Empty state
    .entity-empty {
        display: flex;
        flex-direction: column;
        align-items: center;
        text-align: center;
        gap: 0.6rem;
        padding: 3rem 1.5rem;
    }

    .entity-empty__ring {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 3.5rem;
        height: 3.5rem;
        border-radius: 999px;
        background: var(--ams-slate-50);
        border: 1px solid var(--ams-border);
        color: var(--ams-slate-400);
        font-size: 1.35rem;
        margin-bottom: 0.35rem;
    }

    .entity-empty__title {
        font-size: 0.98rem;
        font-weight: 700;
        color: var(--ams-slate-900);
        margin: 0;
    }

    .entity-empty__desc {
        font-size: 0.87rem;
        color: var(--ams-slate-500);
        margin: 0;
        max-width: 24rem;
    }

    // Footer
    .welcome-footer {
        background-color: #ffffff;
        border-top: 1px solid var(--ams-slate-200);
        font-size: 0.8125rem;
        color: var(--ams-slate-500);
    }

    .welcome-footer-text,
    .welcome-footer-text a {
        color: var(--ams-slate-500);
        text-decoration: none;
    }

    .welcome-footer-text a:hover {
        color: var(--ams-emerald-700);
    }

    .welcome-footer-link {
        display: inline-flex;
        align-items: center;
        color: var(--ams-slate-500);
        text-decoration: none;
        font-size: 0.8125rem;
        font-weight: 500;
        transition: color 0.15s ease;
    }

    .welcome-footer-link:hover {
        color: var(--ams-emerald-700);
        text-decoration: none;
    }
}

.entity-row__office {
    display: inline-block;
    margin: 0.25rem 0 0.5rem 4rem;
    font-size: 0.8125rem;
    color: inherit;
    opacity: 0.75;
    text-decoration: none;
}

.entity-row__office:hover {
    opacity: 1;
    text-decoration: underline;
}
</style>
