<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

withDefaults(
    defineProps<{
        title: string;
        subtitle?: string;
        href?: string;
        initial?: string;
        icon?: string;
        sticky?: boolean;
    }>(),
    { sticky: true },
);
</script>

<template>
    <header class="brandbar" :class="{ 'brandbar--sticky': sticky }">
        <div class="container-fluid px-3 px-md-4">
            <div class="brandbar-row">
                <Link
                    v-if="href"
                    :href="href"
                    class="brandbar-brand"
                >
                    <span class="brandbar-mark">
                        <i v-if="icon" :class="`bi bi-${icon}`"></i>
                        <template v-else>{{ initial }}</template>
                    </span>
                    <span class="brandbar-text">
                        <span class="brandbar-title">{{ title }}</span>
                        <span v-if="subtitle" class="brandbar-subtitle">{{ subtitle }}</span>
                    </span>
                </Link>
                <div v-else class="brandbar-brand brandbar-brand--static">
                    <span class="brandbar-mark">
                        <i v-if="icon" :class="`bi bi-${icon}`"></i>
                        <template v-else>{{ initial }}</template>
                    </span>
                    <span class="brandbar-text">
                        <span class="brandbar-title">{{ title }}</span>
                        <span v-if="subtitle" class="brandbar-subtitle">{{ subtitle }}</span>
                    </span>
                </div>

                <div v-if="$slots.default" class="brandbar-content">
                    <slot />
                </div>
            </div>

            <slot name="below" />
        </div>
    </header>
</template>

<style lang="scss">
.brandbar {
    --bb-emerald-50:  #ecfdf5;
    --bb-emerald-100: #d1fae5;
    --bb-emerald-300: #6ee7b7;
    --bb-emerald-500: #10b981;
    --bb-emerald-700: #047857;
    --bb-slate-200: #e2e8f0;
    --bb-slate-500: #64748b;
    --bb-slate-800: #1e293b;
    --bb-slate-900: #0f172a;

    background-color: rgba(255, 255, 255, 0.85);
    backdrop-filter: saturate(140%) blur(8px);
    -webkit-backdrop-filter: saturate(140%) blur(8px);
    border-bottom: 1px solid var(--bb-slate-200);
}

.brandbar--sticky {
    position: sticky;
    top: 0;
    z-index: 100;
}

.brandbar-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    min-height: 3.5rem;
    padding-block: 0.5rem;
}

.brandbar-brand {
    display: inline-flex;
    align-items: center;
    gap: 0.6rem;
    color: var(--bb-slate-900);
    text-decoration: none;
    flex-shrink: 0;
}

.brandbar-brand:hover {
    color: var(--bb-slate-900);
    text-decoration: none;
}

.brandbar-mark {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.25rem;
    height: 2.25rem;
    border-radius: 10px;
    background: linear-gradient(135deg, var(--bb-emerald-500), var(--bb-emerald-700));
    color: #ffffff;
    font-weight: 700;
    font-size: 1.05rem;
    letter-spacing: 0.02em;
    box-shadow: 0 6px 16px -6px rgba(5, 150, 105, 0.45);

    i {
        font-size: 1.05rem;
    }
}

.brandbar-text {
    display: flex;
    flex-direction: column;
    line-height: 1.15;
    min-width: 0;
}

.brandbar-title {
    font-weight: 700;
    font-size: 0.95rem;
    color: var(--bb-slate-900);
    letter-spacing: -0.01em;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.brandbar-subtitle {
    font-size: 0.7rem;
    font-weight: 500;
    color: var(--bb-slate-500);
    text-transform: uppercase;
    letter-spacing: 0.06em;
}

.brandbar-content {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    flex-grow: 1;
    justify-content: flex-end;
    min-width: 0;
}

/* Beside the buttons of a phone, a long name is cut with an ellipsis instead of running under them. */
@media (max-width: 991.98px) {
    .brandbar-brand {
        flex-shrink: 1;
        min-width: 0;
    }

    .brandbar-mark,
    .brandbar-content {
        flex-shrink: 0;
    }
}
</style>
