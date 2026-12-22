<script setup lang="ts">
/**
 * Sistema → Funcionalidades (TenantFeatureController): every tenant against
 * every tenant feature. Switching a cell only marks the change (amber); the
 * tray below lists the pending changes, warns about features turned on
 * without the ones they need, and saves them together with the user's
 * password. Features forced off (FEATURES_FORCE_OFF) are locked.
 */
import { useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { update } from '@/actions/App/Http/Controllers/TenantFeatureController';
import AdminIcon from '@/admin/components/AdminIcon.vue';
import FeatureSwitch from '@/admin/components/FeatureSwitch.vue';
import PageHeader from '@/admin/components/PageHeader.vue';
import InputError from '@/admin/components/form/InputError.vue';
import AdminLayout from '@/admin/layouts/AdminLayout.vue';
import { useCan } from '@/admin/lib/can';
import { normalize } from '@/admin/lib/entity-names';
import { useTrans } from '@/admin/lib/i18n';
import type { TenantFeatureChange, TenantFeatureOption } from '@/admin/types/models/TenantFeature';

interface TenantRow {
    id: string;
    name: string;
    entity: string | null;
    features: string[];
}

const props = defineProps<{ tenants: TenantRow[]; features: TenantFeatureOption[] }>();

const __ = useTrans();
const can = useCan();

const query = ref('');
const visible = computed(() => {
    const q = normalize(query.value);

    return q ? props.tenants.filter((tenant) => normalize(`${tenant.name} ${tenant.id} ${tenant.entity ?? ''}`).includes(q)) : props.tenants;
});

/** Pending changes by "tenant|feature": the value it will have. */
const changes = ref<Record<string, boolean>>({});
const key = (tenant: TenantRow, feature: TenantFeatureOption | string): string => `${tenant.id}|${typeof feature === 'string' ? feature : feature.value}`;
const stored = (tenant: TenantRow, feature: string): boolean => tenant.features.includes(feature);
const isPending = (tenant: TenantRow, feature: TenantFeatureOption): boolean => key(tenant, feature) in changes.value;
const value = (tenant: TenantRow, feature: string): boolean => changes.value[key(tenant, feature)] ?? stored(tenant, feature);

function toggle(tenant: TenantRow, feature: TenantFeatureOption): void {
    if (feature.forcedOff || !can('tenant-features.update')) {
        return;
    }

    const next = { ...changes.value };

    if (isPending(tenant, feature)) {
        delete next[key(tenant, feature)];
    } else {
        next[key(tenant, feature)] = !stored(tenant, feature.value);
    }

    changes.value = next;
}

const pending = computed(() => props.tenants.flatMap((tenant) => props.features
    .filter((feature) => isPending(tenant, feature))
    .map((feature) => ({ tenant, feature, on: value(tenant, feature.value) }))));

/** Features turned on without what they need (or usually go with). */
const warnings = computed(() => pending.value.filter((change) => change.on).flatMap(({ tenant, feature }) => {
    const missingRequired = feature.requires.filter((needed) => !value(tenant, needed));
    const missingRecommended = feature.recommends.filter((recommended) => !value(tenant, recommended));

    return [
        ...(missingRequired.length ? [{ strong: true, text: __(':tenant: :feature también necesita :features.', { tenant: tenant.name, feature: feature.value, features: missingRequired.join(', ') }) }] : []),
        ...(missingRecommended.length ? [{ strong: false, text: __(':tenant: :feature suele ir con :features.', { tenant: tenant.name, feature: feature.value, features: missingRecommended.join(', ') }) }] : []),
    ];
}));

const form = useForm<{ changes: TenantFeatureChange[]; password: string }>({ changes: [], password: '' });

function discard(): void {
    changes.value = {};
    form.reset();
    form.clearErrors();
}

function save(): void {
    form.changes = pending.value.map(({ tenant, feature, on }) => ({ tenant_id: tenant.id, feature: feature.value, on }));
    form.put(update.url(), {
        preserveScroll: true,
        onSuccess: () => (changes.value = {}),
        onFinish: () => form.reset('password'),
    });
}

const requiresNote = (feature: TenantFeatureOption): string => (feature.requires.length ? __('requiere :count', { count: feature.requires.length }) : '');
</script>

<template>
    <AdminLayout>
        <template #header>
            <PageHeader :title="__('Funcionalidades por tenant')" />
        </template>

        <div class="mb-6 flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
            <p class="max-w-3xl text-sm text-slate-500">{{ __('Todas empiezan apagadas. Marque los cambios y guárdelos juntos con su contraseña. Al encender tenant-settings se copian primero los datos de la entidad.') }}</p>
            <label class="relative block sm:w-80">
                <span class="sr-only">{{ __('Buscar tenant') }}</span>
                <span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-slate-400">
                    <AdminIcon name="magnifying-glass" class="h-4 w-4" />
                </span>
                <input v-model="query" type="search" :placeholder="__('Buscar tenant')" class="field-input !py-2.5 pl-10">
            </label>
        </div>

        <div class="card relative overflow-x-auto p-0">
            <table class="min-w-full divide-y divide-slate-100 text-sm">
                <thead class="bg-emerald-50/60">
                    <tr>
                        <th class="min-w-52 px-6 py-3 text-left align-bottom text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Tenant') }}</th>
                        <th v-for="feature in features" :key="feature.value" class="min-w-24 px-2 py-3 text-center align-bottom" :title="feature.label">
                            <span class="block font-mono text-[11px] font-medium text-slate-700">{{ feature.value }}</span>
                            <span v-if="feature.forcedOff" class="mt-1 block text-[10px] font-medium text-amber-700">{{ __('forzada apagada') }}</span>
                            <span v-else-if="requiresNote(feature)" class="mt-1 block text-[10px] font-medium text-slate-500" :title="feature.requires.join(', ')">{{ requiresNote(feature) }}</span>
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="tenant in visible" :key="tenant.id">
                        <td class="px-6 py-3">
                            <span class="block font-semibold text-slate-900">{{ tenant.name }}</span>
                            <span class="font-mono text-xs text-slate-500">{{ tenant.id }}</span>
                        </td>
                        <td v-for="feature in features" :key="feature.value" class="px-2 py-2 text-center">
                            <FeatureSwitch
                                :on="value(tenant, feature.value)"
                                :pending="isPending(tenant, feature)"
                                :locked="feature.forcedOff"
                                :disabled="!can('tenant-features.update')"
                                :label="__(':feature para :tenant', { feature: feature.value, tenant: tenant.name })"
                                @toggle="toggle(tenant, feature)"
                            />
                        </td>
                    </tr>
                    <tr v-if="!visible.length">
                        <td :colspan="features.length + 1" class="px-6 py-10 text-center text-sm text-slate-500">{{ tenants.length ? __('Ningún tenant coincide con la búsqueda.') : __('Todavía no hay tenants.') }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="mt-4 flex flex-wrap gap-5 text-xs text-slate-600">
            <span class="inline-flex items-center gap-1.5"><span class="h-3.5 w-3.5 rounded bg-emerald-600"></span>{{ __('Encendida') }}</span>
            <span class="inline-flex items-center gap-1.5"><span class="h-3.5 w-3.5 rounded bg-amber-500"></span>{{ __('Cambio sin guardar') }}</span>
            <span class="inline-flex items-center gap-1.5"><span class="h-3.5 w-3.5 rounded border border-dashed border-slate-400 bg-slate-200"></span>{{ __('Apagada por FEATURES_FORCE_OFF (bloqueada)') }}</span>
        </div>

        <form v-if="pending.length" class="sticky bottom-4 mt-6 flex flex-col gap-4 rounded-2xl bg-slate-900 p-5 text-white shadow-xl lg:flex-row lg:items-end lg:justify-between" :aria-label="__('Cambios pendientes')" @submit.prevent="save">
            <div class="min-w-0 flex-1">
                <p class="font-bold">{{ pending.length === 1 ? __('1 cambio sin guardar') : __(':count cambios sin guardar', { count: pending.length }) }}</p>
                <ul class="mt-2 list-disc space-y-0.5 pl-5 text-sm text-slate-300">
                    <li v-for="change in pending" :key="key(change.tenant, change.feature)">
                        {{ change.tenant.name }}: <span class="font-mono">{{ change.feature.value }}</span> → {{ change.on ? __('encender') : __('apagar') }}
                    </li>
                </ul>
                <p v-for="warning in warnings" :key="warning.text" :class="['mt-2 text-sm', warning.strong ? 'text-amber-300' : 'text-slate-300']">{{ warning.text }}</p>
                <InputError :message="form.errors.changes" class="mt-2" />
            </div>
            <div class="flex flex-wrap items-end gap-3">
                <div>
                    <label for="features-password" class="mb-1.5 block text-xs text-slate-300">{{ __('Su contraseña') }}</label>
                    <input id="features-password" v-model="form.password" type="password" autocomplete="current-password" required class="block w-52 rounded-xl border border-slate-700 bg-slate-800 px-3 py-2.5 text-sm text-white focus:border-emerald-500 focus:outline-none">
                    <InputError :message="form.errors.password" class="mt-2" />
                </div>
                <button type="button" class="rounded-xl border border-slate-600 px-4 py-2.5 text-sm font-semibold text-slate-200 hover:bg-slate-800" @click="discard">{{ __('Descartar') }}</button>
                <button type="submit" class="rounded-xl bg-emerald-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-emerald-500" :disabled="form.processing">{{ __('Guardar cambios') }}</button>
            </div>
        </form>
    </AdminLayout>
</template>
