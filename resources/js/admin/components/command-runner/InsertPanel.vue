<script setup lang="ts">
/**
 * The script editor's side panel: tenant ids (as --tenant=<id>), entity
 * slugs, feature names and whole-script templates, written at the editor's
 * cursor. The search filters tenants and entities by name, id or slug.
 */
import { computed, ref } from 'vue';
import AdminIcon from '@/admin/components/AdminIcon.vue';
import { normalize } from '@/admin/lib/entity-names';
import type { ScriptVocabulary } from '@/admin/types/models/AdminCommandRun';

const props = defineProps<{
    vocabulary: ScriptVocabulary;
    /** Where the cursor is, for the hint. */
    cursor: { line: number; atEnd: boolean };
    /** The tenant the templates use: the last one picked here, or the one the page was opened for. */
    templateTenant: string | null;
}>();

const emit = defineEmits<{
    insert: [text: string];
    lines: [lines: string[]];
    pickTenant: [id: string];
}>();

const query = ref('');
const q = computed(() => normalize(query.value));

const tenants = computed(() => props.vocabulary.tenants.filter((tenant) => !q.value || normalize(`${tenant.name} ${tenant.id}`).includes(q.value)));
const entities = computed(() => props.vocabulary.entities.filter((entity) => !q.value || normalize(`${entity.name} ${entity.slug}`).includes(q.value)));

function insertTenant(id: string): void {
    emit('pickTenant', id);
    emit('insert', `--tenant=${id}`);
}

/** The data features, in order; the restyles are visual and are turned on separately. */
const stack = computed(() => props.vocabulary.features.map((feature) => feature.value).filter((value) => !value.endsWith('-restyle')));

function stackTemplate(): void {
    const tenant = props.templateTenant ?? 'ID_DEL_TENANT';

    emit('lines', [`# Encender la pila para ${tenant}`, ...stack.value.map((feature) => `tenants:feature ${feature} --tenant=${tenant} --on`), `tenants:feature --tenant=${tenant}`]);
}

function migrateTemplate(): void {
    emit('lines', ['migrate --force', 'app:sync-admin-permissions', 'tenants:migrate --force']);
}

const sectionTitle = 'mb-2 text-[11px] font-bold uppercase tracking-wider text-slate-500';
</script>

<template>
    <aside class="card flex flex-col gap-5 !p-5" :aria-label="__('Insertar')">
        <div>
            <h2 class="text-base font-bold text-slate-900">{{ __('Insertar en la línea') }}</h2>
            <p class="mt-1 text-xs text-slate-500">
                {{ cursor.atEnd ? __('Se agrega donde está el cursor (aquí: al final de la línea :line).', { line: cursor.line }) : __('Se agrega donde está el cursor (aquí: en la línea :line).', { line: cursor.line }) }}
            </p>
        </div>

        <label class="relative block">
            <span class="sr-only">{{ __('Buscar tenant o entidad') }}</span>
            <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-slate-400">
                <AdminIcon name="magnifying-glass" class="h-4 w-4" />
            </span>
            <input v-model="query" type="search" :placeholder="__('Buscar tenant o entidad')" class="field-input !py-2 pl-9 text-sm">
        </label>

        <div>
            <p :class="sectionTitle">{{ __('Tenants') }}</p>
            <div class="flex max-h-64 flex-col gap-1.5 overflow-y-auto">
                <button v-for="tenant in tenants" :key="tenant.id" type="button" class="flex items-center justify-between gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-left text-sm transition hover:border-emerald-300 hover:bg-emerald-50/60" :title="`--tenant=${tenant.id}`" @click="insertTenant(tenant.id)">
                    <span class="min-w-0 truncate">{{ tenant.name }}</span>
                    <code class="shrink-0 rounded-md bg-emerald-50 px-1.5 py-0.5 font-mono text-[11px] text-emerald-700">{{ tenant.id }}</code>
                </button>
                <p v-if="!tenants.length" class="text-xs text-slate-500">{{ __('Ninguno coincide.') }}</p>
            </div>
        </div>

        <div>
            <p :class="sectionTitle">{{ __('Entidades (slug)') }}</p>
            <div class="flex max-h-40 flex-wrap gap-1.5 overflow-y-auto">
                <button v-for="entity in entities" :key="entity.slug" type="button" class="rounded-lg border border-slate-200 bg-slate-50 px-2 py-1 font-mono text-xs transition hover:border-emerald-300 hover:bg-emerald-50" :title="entity.name" @click="emit('insert', entity.slug)">{{ entity.slug }}</button>
                <p v-if="!entities.length" class="text-xs text-slate-500">{{ __('Ninguna coincide.') }}</p>
            </div>
        </div>

        <div>
            <p :class="sectionTitle">{{ __('Funcionalidades') }}</p>
            <div class="flex flex-wrap gap-1.5">
                <button v-for="feature in vocabulary.features" :key="feature.value" type="button" class="rounded-lg border border-emerald-200 bg-emerald-50 px-2 py-1 font-mono text-xs text-emerald-700 transition hover:bg-emerald-100" :title="feature.label" @click="emit('insert', feature.value)">{{ feature.value }}</button>
            </div>
        </div>

        <div>
            <p :class="sectionTitle">{{ __('Plantillas') }}</p>
            <div class="flex flex-col gap-1.5">
                <button type="button" class="btn-secondary !justify-start !px-3 !py-2 text-left" :title="templateTenant ? '' : __('Elija primero un tenant arriba')" @click="stackTemplate">{{ __('Encender la pila para un tenant') }}</button>
                <button type="button" class="btn-secondary !justify-start !px-3 !py-2 text-left" @click="migrateTemplate">{{ __('Migrar y sincronizar permisos') }}</button>
            </div>
        </div>
    </aside>
</template>
