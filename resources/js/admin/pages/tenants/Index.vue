<script setup lang="ts">
/**
 * Entidades → Tenants (TenantController@index): every tenant with its id
 * (copy it into a command), its entity, domains and how many features it
 * has on. Clicking a row shows its card: the feature switches (each change
 * asks for the password and is saved by TenantFeatureController, like the
 * matrix), and links to its entity and to the command runner.
 */
import { Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { index as commandRunsIndex } from '@/actions/App/Http/Controllers/AdminCommandRunController';
import { edit as entityEdit } from '@/actions/App/Http/Controllers/EntityController';
import { index as featuresIndex, update as featuresUpdate } from '@/actions/App/Http/Controllers/TenantFeatureController';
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
    entity: { id: string; slug: string; name: string } | null;
    domains: string[];
    features: string[];
}

const props = defineProps<{ tenants: TenantRow[]; features: TenantFeatureOption[]; commandRunner: boolean }>();

const __ = useTrans();
const can = useCan();

const query = ref('');
const visible = computed(() => {
    const q = normalize(query.value);

    return q
        ? props.tenants.filter((tenant) => normalize([tenant.name, tenant.id, tenant.entity?.name, tenant.entity?.slug, ...tenant.domains].join(' ')).includes(q))
        : props.tenants;
});

const selectedId = ref<string | null>(props.tenants[0]?.id ?? null);
const selected = computed(() => props.tenants.find((tenant) => tenant.id === selectedId.value) ?? null);

function select(tenant: TenantRow): void {
    selectedId.value = tenant.id;
    cancel();
}

/** Features on, out of the ones that can be on (forced-off ones cannot). */
const countOn = (tenant: TenantRow): number => tenant.features.filter((value) => !props.features.find((feature) => feature.value === value)?.forcedOff).length;
const percentOn = (tenant: TenantRow): string => `${props.features.length ? Math.round((countOn(tenant) / props.features.length) * 100) : 0}%`;

const copied = ref<string | null>(null);
let copiedTimer: ReturnType<typeof setTimeout> | undefined;

async function copy(id: string): Promise<void> {
    await navigator.clipboard?.writeText(id);
    copied.value = id;
    clearTimeout(copiedTimer);
    copiedTimer = setTimeout(() => (copied.value = null), 1500);
}

// One switch at a time, confirmed with the password.
const form = useForm<{ changes: TenantFeatureChange[]; password: string }>({ changes: [], password: '' });
const pending = computed(() => form.changes[0] ?? null);

function toggle(feature: TenantFeatureOption): void {
    if (!selected.value || feature.forcedOff || !can('tenant-features.update')) {
        return;
    }

    const on = !selected.value.features.includes(feature.value);
    form.changes = pending.value?.feature === feature.value ? [] : [{ tenant_id: selected.value.id, feature: feature.value, on }];
    form.clearErrors();
}

function cancel(): void {
    form.changes = [];
    form.password = '';
    form.clearErrors();
}

function save(): void {
    form.put(featuresUpdate.url(), {
        preserveScroll: true,
        onSuccess: () => cancel(),
        onFinish: () => form.reset('password'),
    });
}

const missing = computed(() => {
    if (!pending.value?.on || !selected.value) {
        return [];
    }

    const feature = props.features.find((option) => option.value === pending.value?.feature);

    return (feature?.requires ?? []).filter((value) => !selected.value?.features.includes(value));
});

const isOn = (feature: TenantFeatureOption): boolean => (pending.value?.feature === feature.value ? pending.value.on : !!selected.value?.features.includes(feature.value));
</script>

<template>
    <AdminLayout>
        <template #header>
            <PageHeader :title="__('Tenants')" />
        </template>

        <div class="mb-6 flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
            <p class="max-w-2xl text-sm text-slate-500">{{ __('Cada tenant es la base de datos de una entidad. Copie su id, vea sus funcionalidades y ábralo para editarlo.') }}</p>
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                <label class="relative block sm:w-80">
                    <span class="sr-only">{{ __('Buscar tenant') }}</span>
                    <span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-slate-400">
                        <AdminIcon name="magnifying-glass" class="h-4 w-4" />
                    </span>
                    <input v-model="query" type="search" :placeholder="__('Buscar por nombre, id o dominio')" class="field-input !py-2.5 pl-10">
                </label>
                <Link v-if="can('tenant-features.view')" :href="featuresIndex.url()" class="btn-primary !px-4 !py-2.5">
                    <AdminIcon name="adjustments" class="h-4 w-4" />
                    {{ __('Matriz de funcionalidades') }}
                </Link>
            </div>
        </div>

        <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
            <div class="card relative overflow-x-auto p-0">
                <table class="min-w-full divide-y divide-slate-100">
                    <thead class="bg-emerald-50/60">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Tenant') }}</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">Id</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Dominios') }}</th>
                            <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Funcionalidades') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="tenant in visible" :key="tenant.id" :class="['cursor-pointer transition', tenant.id === selectedId ? 'bg-emerald-50' : 'hover:bg-emerald-50/40']" @click="select(tenant)">
                            <td class="px-6 py-4">
                                <button type="button" class="block text-left focus:outline-none focus-visible:underline" @click.stop="select(tenant)">
                                    <span class="block text-sm font-semibold text-slate-900">{{ tenant.name }}</span>
                                    <span class="mt-0.5 block text-xs text-slate-500">{{ tenant.entity ? __('Entidad: :name', { name: tenant.entity.slug }) : __('Sin entidad') }}</span>
                                </button>
                            </td>
                            <td class="px-4 py-4">
                                <span class="inline-flex items-center gap-1.5 rounded-lg bg-slate-100 px-2 py-1 font-mono text-xs text-slate-700">
                                    {{ tenant.id }}
                                    <button type="button" class="text-slate-500 transition hover:text-emerald-700" :title="copied === tenant.id ? __('Copiado') : __('Copiar id')" @click.stop="copy(tenant.id)">
                                        <AdminIcon :name="copied === tenant.id ? 'check' : 'document-duplicate'" class="h-3.5 w-3.5" />
                                        <span class="sr-only">{{ __('Copiar id') }}</span>
                                    </button>
                                </span>
                            </td>
                            <td class="px-4 py-4 text-xs text-slate-600">
                                <span v-for="domain in tenant.domains" :key="domain" class="block">{{ domain }}</span>
                                <span v-if="!tenant.domains.length" class="text-slate-400">—</span>
                            </td>
                            <td class="whitespace-nowrap px-6 py-4">
                                <span class="inline-flex items-center gap-2 text-xs text-slate-700">
                                    <span class="inline-block h-1.5 w-16 overflow-hidden rounded-full bg-slate-200"><span class="block h-1.5 bg-emerald-600" :style="{ width: percentOn(tenant) }"></span></span>
                                    {{ __(':count de :total', { count: countOn(tenant), total: features.length }) }}
                                </span>
                            </td>
                        </tr>
                        <tr v-if="!visible.length">
                            <td colspan="4" class="px-6 py-10 text-center text-sm text-slate-500">{{ tenants.length ? __('Ningún tenant coincide con la búsqueda.') : __('Todavía no hay tenants.') }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <section v-if="selected" class="card space-y-4 xl:sticky xl:top-24" :aria-label="__('Tenant seleccionado')">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('Tenant') }}</p>
                    <h2 class="mt-1 text-xl font-extrabold text-slate-900">{{ selected.name }}</h2>
                    <p class="mt-1 break-all font-mono text-xs text-slate-600">{{ selected.id }}</p>
                </div>

                <div class="flex flex-wrap gap-2">
                    <Link v-if="selected.entity && can('entities.update')" :href="entityEdit.url(selected.entity.id)" class="btn-secondary !px-3 !py-1.5 !text-xs">{{ __('Abrir la entidad') }}</Link>
                    <Link v-if="commandRunner" :href="commandRunsIndex.url({ query: { tenant: selected.id } })" class="btn-secondary !px-3 !py-1.5 !text-xs">{{ __('Usar en un script') }}</Link>
                </div>

                <div class="border-t border-slate-100 pt-4">
                    <h3 class="mb-3 text-sm font-bold text-slate-900">{{ __('Funcionalidades') }}</h3>
                    <ul class="space-y-2.5">
                        <li v-for="feature in features" :key="feature.value" class="flex items-center justify-between gap-3">
                            <span class="min-w-0 text-sm text-slate-700">
                                {{ feature.label }}
                                <span class="block font-mono text-[11px] text-slate-500">{{ feature.value }}<template v-if="feature.forcedOff"> · {{ __('forzada apagada') }}</template></span>
                            </span>
                            <FeatureSwitch
                                :on="isOn(feature)"
                                :pending="pending?.feature === feature.value"
                                :locked="feature.forcedOff"
                                :disabled="!can('tenant-features.update')"
                                :label="__(':feature para :tenant', { feature: feature.value, tenant: selected.name })"
                                @toggle="toggle(feature)"
                            />
                        </li>
                    </ul>

                    <form v-if="pending" class="mt-4 space-y-3 rounded-xl bg-slate-900 p-4 text-white" @submit.prevent="save">
                        <p class="text-sm font-semibold">{{ pending.on ? __('Encender :feature', { feature: pending.feature }) : __('Apagar :feature', { feature: pending.feature }) }}</p>
                        <p v-if="missing.length" class="text-xs text-amber-300">{{ __('También necesita: :features.', { features: missing.join(', ') }) }}</p>
                        <p v-if="pending.on && pending.feature === 'tenant-settings'" class="text-xs text-slate-300">{{ __('Primero se copian los datos de la entidad a su base de datos.') }}</p>
                        <div>
                            <label for="tenant-feature-password" class="mb-1 block text-xs text-slate-300">{{ __('Su contraseña') }}</label>
                            <input id="tenant-feature-password" v-model="form.password" type="password" autocomplete="current-password" required class="block w-full rounded-lg border border-slate-700 bg-slate-800 px-3 py-2 text-sm text-white focus:border-emerald-500 focus:outline-none">
                            <InputError :message="form.errors.password ?? form.errors.changes" class="mt-2" />
                        </div>
                        <div class="flex gap-2">
                            <button type="button" class="rounded-lg border border-slate-600 px-3 py-2 text-xs font-semibold text-slate-200 hover:bg-slate-800" @click="cancel">{{ __('Descartar') }}</button>
                            <button type="submit" class="rounded-lg bg-emerald-600 px-3 py-2 text-xs font-semibold text-white hover:bg-emerald-500" :disabled="form.processing">{{ __('Guardar cambios') }}</button>
                        </div>
                    </form>
                    <p v-else class="mt-4 text-xs text-slate-500">{{ __('Se cambian en la matriz o aquí; cada cambio pide su contraseña.') }}</p>
                </div>
            </section>
        </div>
    </AdminLayout>
</template>
