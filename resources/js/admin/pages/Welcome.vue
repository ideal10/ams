<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { index as dashboard } from '@/actions/App/Admin/Http/Controllers/DashboardController';
import { useAppName } from '@/shared/composables/useAppName';
import { useFlashMessages } from '@/shared/composables/useFlashMessages';
import FlashMessages from '@/shared/components/FlashMessages.vue';
import Copyright from '@/shared/components/Copyright.vue';
import BrandBar from '@/public/components/BrandBar.vue';
import type { TenantPage } from '@/admin/types/TenantPage';

const appName = useAppName();
const flash = useFlashMessages();
const hasFlash = computed(() => Boolean(flash.error || flash.warning || flash.success || flash.info));

defineProps<{ pages: TenantPage[] }>();

const capabilities = [
    {
        icon: 'building',
        title: 'Gestión institucional',
        description:
            'Administración multi-entidad con separación lógica de datos, usuarios y procesos por tenant.',
    },
    {
        icon: 'cash-coin',
        title: 'Recaudo en línea',
        description:
            'Pagos electrónicos integrados, conciliación bancaria y trazabilidad completa de transacciones.',
    },
    {
        icon: 'people',
        title: 'Atención al ciudadano',
        description:
            'Portales públicos para consulta de obligaciones, descarga de paz y salvos y pagos en línea.',
    },
];

function initialOf(name: string): string {
    return (name?.trim()?.[0] ?? '?').toUpperCase();
}
</script>

<template>
    <Head :title="appName"></Head>

    <div id="ams-welcome" class="d-flex flex-column">
        <BrandBar :title="appName" subtitle="Plataforma central" initial="A" />

        <main class="flex-grow-1">
            <div v-if="hasFlash" class="container pt-4">
                <FlashMessages></FlashMessages>
            </div>

            <section class="welcome-hero">
                <div class="container position-relative">
                    <div class="welcome-eyebrow">
                        <span class="welcome-eyebrow-dot"></span>
                        Sistema AMS · Administración financiera
                    </div>
                    <h1 class="welcome-title mt-3">
                        Plataforma para la gestión financiera de
                        <span class="welcome-title-accent">entidades públicas</span>
                    </h1>
                    <p class="welcome-lead mt-3">
                        AMS centraliza los módulos de impuestos, tesorería y atención al ciudadano de cada entidad
                        vinculada. Selecciona la entidad a la que deseas acceder para continuar.
                    </p>
                </div>
            </section>

            <section class="container pb-5">
                <div class="d-flex align-items-end justify-content-between mb-4 flex-wrap gap-2">
                    <div>
                        <div class="welcome-kicker">Acceso a portales</div>
                        <h2 class="welcome-section mt-1">Entidades disponibles</h2>
                    </div>
                    <span class="welcome-count">
                        <i class="bi bi-buildings"></i>
                        {{ pages.length }} {{ pages.length === 1 ? 'entidad' : 'entidades' }}
                    </span>
                </div>

                <div v-if="pages.length === 0" class="welcome-empty">
                    <i class="bi bi-buildings"></i>
                    <p class="mb-0">Aún no hay entidades configuradas en esta instancia.</p>
                </div>

                <div v-else class="row g-4">
                    <div v-for="page in pages" :key="page.name" class="col-md-6 col-lg-4">
                        <a :href="page.href" class="welcome-card h-100">
                            <div class="welcome-card-head">
                                <span class="welcome-card-avatar">{{ initialOf(page.name) }}</span>
                                <div class="flex-grow-1 min-w-0">
                                    <div v-if="page.department" class="welcome-card-eyebrow">{{ page.department }}</div>
                                    <h3 class="welcome-card-title">{{ page.name }}</h3>
                                </div>
                            </div>
                            <p v-if="page.slogan" class="welcome-card-slogan">{{ page.slogan }}</p>
                            <span class="welcome-card-cta">
                                <span>Acceder al portal</span>
                                <i class="bi bi-arrow-right"></i>
                            </span>
                        </a>
                    </div>
                </div>
            </section>

            <section class="container pb-5">
                <div class="mb-4">
                    <div class="welcome-kicker">Capacidades</div>
                    <h2 class="welcome-section mt-1">Sobre el sistema</h2>
                </div>
                <div class="row g-3 row-cols-1 row-cols-md-3">
                    <div v-for="capability in capabilities" :key="capability.title" class="col">
                        <div class="welcome-feature h-100">
                            <div class="welcome-feature-icon">
                                <i :class="`bi bi-${capability.icon}`"></i>
                            </div>
                            <h3 class="welcome-feature-title">{{ capability.title }}</h3>
                            <p class="welcome-feature-desc">{{ capability.description }}</p>
                        </div>
                    </div>
                </div>
            </section>
        </main>

        <footer class="welcome-footer">
            <div class="container d-flex flex-wrap justify-content-between align-items-center gap-2 py-3">
                <span class="welcome-footer-text"><Copyright></Copyright></span>
                <Link :href="dashboard().url" class="welcome-footer-link">
                    <i class="bi bi-shield-lock me-1"></i>
                    Acceso administrativo
                </Link>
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
    --ams-emerald-300: #6ee7b7;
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

    --ams-shadow-sm: 0 1px 2px rgba(15, 23, 42, 0.04), 0 1px 3px rgba(15, 23, 42, 0.05);
    --ams-shadow-md: 0 8px 24px -8px rgba(15, 23, 42, 0.10), 0 4px 8px -4px rgba(15, 23, 42, 0.06);
    --ams-shadow-lg: 0 18px 40px -18px rgba(5, 150, 105, 0.30), 0 8px 16px -8px rgba(15, 23, 42, 0.08);
    --ams-shadow-emerald: 0 6px 16px -6px rgba(5, 150, 105, 0.45);

    width: 100%;
    height: 100%;
    overflow-y: auto;
    background-color: var(--ams-slate-50);
    color: var(--ams-slate-800);
    font-family: 'Inter', system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
    font-size: 15px;

    h1, h2, h3, h4, h5, h6 {
        color: var(--ams-slate-900);
    }

    // Hero
    .welcome-hero {
        position: relative;
        overflow: hidden;
        padding: 3.5rem 0 4rem;
        background:
            radial-gradient(60rem 28rem at 15% -10%, rgba(16, 185, 129, 0.18), transparent 60%),
            radial-gradient(48rem 24rem at 90% 10%, rgba(4, 120, 87, 0.12), transparent 65%),
            linear-gradient(180deg, #ffffff 0%, var(--ams-slate-50) 100%);
    }

    .welcome-hero::after {
        content: '';
        position: absolute;
        inset: 0;
        background-image:
            linear-gradient(rgba(15, 23, 42, 0.04) 1px, transparent 1px),
            linear-gradient(90deg, rgba(15, 23, 42, 0.04) 1px, transparent 1px);
        background-size: 32px 32px;
        mask-image: radial-gradient(closest-side at 50% 0%, black 0%, transparent 70%);
        opacity: 0.45;
        pointer-events: none;
    }

    .welcome-eyebrow {
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        font-size: 0.75rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.08em;
        color: var(--ams-emerald-700);
        background-color: rgba(255, 255, 255, 0.7);
        border: 1px solid var(--ams-emerald-100);
        padding: 0.35rem 0.7rem;
        border-radius: 999px;
        box-shadow: var(--ams-shadow-sm);
    }

    .welcome-eyebrow-dot {
        width: 0.4rem;
        height: 0.4rem;
        border-radius: 999px;
        background-color: var(--ams-emerald-500);
    }

    .welcome-title {
        font-size: clamp(1.75rem, 3vw + 0.5rem, 2.5rem);
        font-weight: 800;
        line-height: 1.15;
        letter-spacing: -0.02em;
        color: var(--ams-slate-900);
        max-width: 52rem;
        margin: 0;
    }

    .welcome-title-accent {
        background: linear-gradient(135deg, var(--ams-emerald-600), var(--ams-emerald-800));
        -webkit-background-clip: text;
        background-clip: text;
        -webkit-text-fill-color: transparent;
    }

    .welcome-lead {
        font-size: 1.0625rem;
        line-height: 1.65;
        color: var(--ams-slate-600);
        max-width: 44rem;
        margin: 0;
    }

    // Section structure
    .welcome-kicker {
        font-size: 0.7rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.1em;
        color: var(--ams-emerald-700);
    }

    .welcome-section {
        font-size: 1.5rem;
        font-weight: 700;
        letter-spacing: -0.01em;
        color: var(--ams-slate-900);
        margin: 0;
    }

    .welcome-count {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        font-size: 0.8rem;
        font-weight: 600;
        color: var(--ams-slate-600);
        background-color: #ffffff;
        border: 1px solid var(--ams-slate-200);
        padding: 0.4rem 0.8rem;
        border-radius: 999px;
        box-shadow: var(--ams-shadow-sm);

        i {
            color: var(--ams-emerald-600);
            font-size: 0.85rem;
        }
    }

    // Tenant cards — the centerpiece
    .welcome-card {
        position: relative;
        display: flex;
        flex-direction: column;
        background-color: #ffffff;
        border: 1px solid var(--ams-slate-200);
        border-radius: 16px;
        padding: 1.5rem 1.5rem 1.25rem;
        color: var(--ams-slate-800);
        text-decoration: none;
        box-shadow: var(--ams-shadow-sm);
        overflow: hidden;
        transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease;
    }

    .welcome-card:hover {
        text-decoration: none;
        border-color: var(--ams-emerald-200);
        box-shadow: var(--ams-shadow-lg);
        transform: translateY(-3px);
    }

    .welcome-card-head {
        display: flex;
        align-items: center;
        gap: 0.85rem;
        margin-bottom: 0.9rem;
    }

    .welcome-card-avatar {
        flex-shrink: 0;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 2.75rem;
        height: 2.75rem;
        border-radius: 12px;
        background: linear-gradient(135deg, var(--ams-emerald-500), var(--ams-emerald-700));
        color: #ffffff;
        font-weight: 700;
        font-size: 1.1rem;
        letter-spacing: 0.02em;
        box-shadow: var(--ams-shadow-emerald);
    }

    .min-w-0 {
        min-width: 0;
    }

    .welcome-card-eyebrow {
        font-size: 0.7rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.07em;
        color: var(--ams-slate-500);
        margin-bottom: 0.2rem;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .welcome-card-title {
        font-size: 1.05rem;
        font-weight: 700;
        color: var(--ams-slate-900);
        margin: 0;
        line-height: 1.3;
        letter-spacing: -0.01em;
    }

    .welcome-card-slogan {
        font-size: 0.875rem;
        color: var(--ams-slate-600);
        margin: 0 0 1.25rem;
        line-height: 1.55;
        flex-grow: 1;
    }

    .welcome-card-cta {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.45rem;
        width: 100%;
        background: linear-gradient(135deg, var(--ams-emerald-600), var(--ams-emerald-700));
        color: #ffffff;
        font-size: 0.85rem;
        font-weight: 600;
        padding: 0.625rem 1rem;
        border-radius: 10px;
        box-shadow: var(--ams-shadow-emerald);
        transition: background 0.2s ease, transform 0.2s ease;

        i {
            font-size: 0.95rem;
            transition: transform 0.2s ease;
        }
    }

    .welcome-card:hover .welcome-card-cta {
        background: linear-gradient(135deg, var(--ams-emerald-700), var(--ams-emerald-800));
    }

    .welcome-card:hover .welcome-card-cta i {
        transform: translateX(3px);
    }

    // Empty state
    .welcome-empty {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 0.75rem;
        background-color: #ffffff;
        border: 1px dashed var(--ams-slate-300);
        border-radius: 16px;
        padding: 3rem 1rem;
        color: var(--ams-slate-500);
        font-size: 0.9rem;

        i {
            font-size: 2rem;
            color: var(--ams-slate-400);
        }
    }

    // Capabilities
    .welcome-feature {
        position: relative;
        background-color: #ffffff;
        border: 1px solid var(--ams-slate-200);
        border-radius: 14px;
        padding: 1.5rem;
        box-shadow: var(--ams-shadow-sm);
        transition: border-color 0.2s ease, box-shadow 0.2s ease, transform 0.2s ease;
    }

    .welcome-feature:hover {
        border-color: var(--ams-emerald-200);
        box-shadow: var(--ams-shadow-md);
        transform: translateY(-2px);
    }

    .welcome-feature-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 2.75rem;
        height: 2.75rem;
        border-radius: 12px;
        background: linear-gradient(135deg, var(--ams-emerald-50), var(--ams-emerald-100));
        color: var(--ams-emerald-700);
        margin-bottom: 1rem;
        border: 1px solid var(--ams-emerald-100);

        i {
            font-size: 1.25rem;
        }
    }

    .welcome-feature-title {
        font-size: 1rem;
        font-weight: 700;
        color: var(--ams-slate-900);
        margin: 0 0 0.4rem;
        letter-spacing: -0.01em;
    }

    .welcome-feature-desc {
        font-size: 0.875rem;
        color: var(--ams-slate-600);
        line-height: 1.6;
        margin: 0;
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
</style>
