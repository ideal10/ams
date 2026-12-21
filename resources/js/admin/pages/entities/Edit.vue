<script setup lang="ts">
/**
 * Entity editor: ideal-10.com's entity form (logo picker, name, link rows)
 * merged with AMS. Left: the directory card (logo, name, slug, subdomain,
 * level, parent, state) and the integrations of its tenant. Right: its other
 * links, the accesses built from the subdomain, and AMS (tenant, domains,
 * portals, Office modules).
 *
 * The entity and each link share the "logo target" shape, so one picker
 * serves all of them: `uploaded` (URL of the stored image), `clientId` (the
 * client whose logo it reuses), `file`/`preview` (picked in this session,
 * uploaded on save; links take client logos only) and `removeLogo`.
 *
 * The tenant's name and domains are saved apart (TenantController::update):
 * changing the domains re-syncs the entity's subdomain. While the tenant has
 * `tenant-settings` off, its business data and PDF logo and signature are
 * saved there too, as main's tenant form did; once it is on, the entity's
 * staff edit them in Office.
 */
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, reactive, ref, watch } from 'vue';
import { index as directory } from '@/actions/App/Http/Controllers/EntityDirectoryController';
import { destroy, update } from '@/actions/App/Http/Controllers/EntityController';
import { index as paymentSettingsIndex } from '@/actions/App/Http/Controllers/ElectronicPaymentSettingController';
import { index as bridgeIndex } from '@/actions/App/Http/Controllers/FinancieroBridgeController';
import { update as updateTenant } from '@/actions/App/Http/Controllers/TenantController';
import AdminIcon from '@/admin/components/AdminIcon.vue';
import BackLink from '@/admin/components/BackLink.vue';
import DeleteModal from '@/admin/components/DeleteModal.vue';
import LogoPicker from '@/admin/components/LogoPicker.vue';
import PageHeader from '@/admin/components/PageHeader.vue';
import InputError from '@/admin/components/form/InputError.vue';
import AdminLayout from '@/admin/layouts/AdminLayout.vue';
import { initials, normalize } from '@/admin/lib/entity-names';
import { useTrans } from '@/admin/lib/i18n';
import type { EntityFormOptions, LogoClient, TenantMode } from '@/admin/types/EntityFormOptions';

interface EditedEntity {
    id: string;
    slug: string;
    name: string;
    subdomain: string | null;
    code: string | null;
    parent_id: string | null;
    entity_level_id: number | null;
    tenant_id: string | null;
    is_active: boolean;
    is_listed: boolean;
    is_office_enabled: boolean;
    is_counter_enabled: boolean;
}

interface LogoTarget {
    uid: number;
    uploaded: string | null;
    clientId: number | null;
    file: File | null;
    preview: string | null;
    removeLogo: boolean;
}

interface LinkRow extends LogoTarget {
    id: number | null;
    name: string;
    href: string;
}

/** The tenant business data fields Admin edits while tenant-settings is off (TenantController::BUSINESS_FIELDS). */
type TenantBusinessField = 'entity' | 'department' | 'identification_number' | 'slogan' | 'address' | 'email' | 'website' | 'phone_number';

const props = defineProps<{
    entity: EditedEntity;
    identity: { uploaded: string | null; clientId: number | null };
    rows: { id: number; name: string; href: string; clientId: number | null }[];
    clients: LogoClient[];
    suggestions: string[];
    urls: { financiero: string | null; counter: string | null; office: string | null };
    tenant: {
        id: string;
        name: string;
        domains: string[];
        /** tenant-settings is off: Admin still edits the business data and images. */
        managesEntitySettings: boolean;
        settings: Record<TenantBusinessField, string | null> | null;
        images: { logo: string | null; signature: string | null } | null;
    } | null;
    integrations: {
        paymentSettings: { total: number; active: number } | null;
        financiero: { hasApiToken: boolean; hasServiceToken: boolean };
    } | null;
    domainSuffix: string | null;
    financieroDomain: string | null;
    modules: string[];
} & EntityFormOptions>();

const __ = useTrans();
const page = usePage();
const errors = computed<Record<string, string>>(() => (page.props.errors ?? {}) as Record<string, string>);

let nextUid = 0;
const makeTarget = (state: { uploaded?: string | null; clientId?: number | null } = {}): LogoTarget => ({
    uid: ++nextUid,
    uploaded: state.uploaded ?? null,
    clientId: state.clientId ?? null,
    file: null,
    preview: null,
    removeLogo: false,
});
const makeRow = (row: { id?: number; name?: string; href?: string; clientId?: number | null } = {}): LinkRow => ({
    ...makeTarget({ clientId: row.clientId }),
    id: row.id ?? null,
    name: row.name ?? '',
    href: row.href ?? '',
});

/** The entity's own fields; submitted with the logo and the rows. */
const fields = reactive({
    name: props.entity.name,
    slug: props.entity.slug,
    code: props.entity.code,
    subdomain: props.entity.subdomain ?? '',
    parent_id: props.entity.parent_id,
    entity_level_id: props.entity.entity_level_id,
    tenant_mode: 'none' as TenantMode,
    tenant_id: props.entity.tenant_id,
    is_active: props.entity.is_active,
    is_listed: props.entity.is_listed,
    is_office_enabled: props.entity.is_office_enabled,
    is_counter_enabled: props.entity.is_counter_enabled,
    modules: [...props.modules],
});
const identity = reactive(makeTarget(props.identity));
const rows = ref<LinkRow[]>(props.rows.map((row) => makeRow(row)));
const clientsById = computed(() => Object.fromEntries(props.clients.map((client) => [client.id, client])));
const processing = ref(false);
const deleteModal = ref<InstanceType<typeof DeleteModal> | null>(null);

/** Without a tenant, the portals stay off unless one is attached or created here. */
const hasTenant = computed(() => props.tenant !== null || fields.tenant_mode === 'new' || (fields.tenant_mode === 'existing' && !!fields.tenant_id));

watch(hasTenant, (has) => {
    if (!has) {
        fields.is_office_enabled = false;
        fields.is_counter_enabled = false;
    }
});

watch(() => fields.tenant_mode, (mode) => {
    if (mode !== 'existing') {
        fields.tenant_id = null;
    }
});

const availableSuggestions = computed(() => {
    const used = rows.value.map((row) => normalize(row.name));

    return props.suggestions.filter((suggestion) => !used.includes(normalize(suggestion)));
});

const rowErrors = (index: number): string[] => ['name', 'href', 'client_id']
    .map((field) => errors.value[`links.${index}.${field}`])
    .filter((message): message is string => !!message);

/** The accesses built from the saved subdomain and portals; they change after saving. */
const accesses = computed(() => [
    { label: __('Pagos y consultas'), detail: __('Counter, portal de los ciudadanos'), url: props.urls.counter, missing: __('Portal no disponible') },
    { label: __('Acceso funcionarios'), detail: __('Office, portal de los funcionarios'), url: props.urls.office, missing: __('Portal no disponible') },
    { label: __('Financiero'), detail: __('Sistema financiero de la entidad'), url: props.urls.financiero, missing: __('Sin subdominio') },
]);

// ---- Logos ------------------------------------------------------------

function logoSrc(target: LogoTarget): string | null {
    if (target.preview) {
        return target.preview;
    }

    if (target.clientId) {
        return clientsById.value[target.clientId]?.img ?? null;
    }

    return target.removeLogo ? null : target.uploaded;
}

function logoSource(target: LogoTarget): string {
    if (target.preview) {
        return __('Imagen nueva (se sube al guardar)');
    }

    if (target.clientId) {
        return __('Logo de :name', { name: clientsById.value[target.clientId]?.name ?? __('cliente') });
    }

    return target.uploaded && !target.removeLogo ? __('Imagen subida') : '';
}

function resetPreview(target: LogoTarget): void {
    if (target.preview) {
        URL.revokeObjectURL(target.preview);
    }

    target.preview = null;
    target.file = null;
}

const fileInput = ref<HTMLInputElement | null>(null);
const picker = reactive<{ open: boolean; target: LogoTarget | null; label: string }>({ open: false, target: null, label: '' });

function openPicker(target: LogoTarget, label: string): void {
    Object.assign(picker, { open: true, target, label });
}

function chooseClient(client: LogoClient): void {
    const target = picker.target;

    if (target) {
        resetPreview(target);

        if (target === identity && fileInput.value) {
            fileInput.value.value = '';
        }

        target.clientId = client.id;
        target.removeLogo = target.uploaded !== null;
    }

    picker.open = false;
}

function chooseUpload(): void {
    fileInput.value?.click();
    picker.open = false;
}

function pickFile(event: Event): void {
    const file = (event.target as HTMLInputElement).files?.[0];

    if (!file) {
        return;
    }

    resetPreview(identity);
    identity.file = file;
    identity.preview = URL.createObjectURL(file);
    identity.clientId = null;
    identity.removeLogo = false;
}

function clearLogo(target: LogoTarget): void {
    resetPreview(target);

    if (target === identity && fileInput.value) {
        fileInput.value.value = '';
    }

    target.clientId = null;
    target.removeLogo = target.uploaded !== null;
}

onBeforeUnmount(() => resetPreview(identity));

// ---- Rows -------------------------------------------------------------

function addRow(rowName = ''): void {
    rows.value.push(makeRow({ name: rowName }));
    nextTick(() => {
        const inputs = document.querySelectorAll<HTMLInputElement>('[data-row-name]');
        inputs[inputs.length - 1]?.focus();
    });
}

function removeRow(index: number): void {
    rows.value.splice(index, 1);
}

function moveRow(index: number, step: number): void {
    const target = index + step;

    if (target < 0 || target >= rows.value.length) {
        return;
    }

    const [row] = rows.value.splice(index, 1);
    rows.value.splice(target, 0, row as LinkRow);
}

// ---- Save -------------------------------------------------------------

/**
 * Sent as multipart (the logo): links left out of the form are removed on
 * the server, so an empty list needs no marker.
 */
function submit(): void {
    const data = {
        ...fields,
        // Multipart drops an empty list: no module is sent as null.
        modules: fields.modules.length ? fields.modules : null,
        subdomain: fields.subdomain || null,
        logo: identity.file,
        client_id: identity.clientId,
        remove_logo: identity.removeLogo,
        links: rows.value.map((row) => ({ id: row.id, client_id: row.clientId, name: row.name, href: row.href })),
        _method: 'put',
    };

    router.post(update.url(props.entity.id), data, {
        forceFormData: true,
        queryStringArrayFormat: 'indices',
        preserveScroll: true,
        preserveState: 'errors',
        onStart: () => (processing.value = true),
        onFinish: () => (processing.value = false),
    });
}

// ---- Tenant -------------------------------------------------------------

const businessFields: TenantBusinessField[] = ['entity', 'department', 'identification_number', 'slogan', 'address', 'email', 'website', 'phone_number'];

const businessLabels: Record<TenantBusinessField, string> = {
    entity: 'Nombre legal de la entidad',
    department: 'Departamento',
    identification_number: 'NIT',
    slogan: 'Lema',
    address: 'Dirección',
    email: 'Correo electrónico',
    website: 'Sitio web',
    phone_number: 'Teléfono',
};

const managesEntitySettings = computed(() => !!props.tenant?.managesEntitySettings);

const tenantForm = useForm<{
    name: string;
    domains: { domain: string }[];
    settings: Record<TenantBusinessField, string>;
    image_file: File | null;
    signature_file: File | null;
}>({
    name: props.tenant?.name ?? '',
    domains: (props.tenant?.domains ?? []).map((domain) => ({ domain })),
    settings: Object.fromEntries(businessFields.map((field) => [field, props.tenant?.settings?.[field] ?? ''])) as Record<TenantBusinessField, string>,
    image_file: null,
    signature_file: null,
});

function addDomain(): void {
    tenantForm.domains.push({ domain: '' });
}

function saveTenant(): void {
    if (!props.tenant) {
        return;
    }

    if (!managesEntitySettings.value) {
        tenantForm.transform((data) => ({ name: data.name, domains: data.domains })).put(updateTenant.url(props.tenant.id), { preserveScroll: true });

        return;
    }

    // PHP only reads uploaded files from a POST body, so the update is a POST
    // with a spoofed method (TenantImageUploadTest covers that shape).
    tenantForm
        .transform((data) => ({
            _method: 'put',
            name: data.name,
            domains: data.domains,
            ...data.settings,
            ...(data.image_file ? { image_file: data.image_file } : {}),
            ...(data.signature_file ? { signature_file: data.signature_file } : {}),
        }))
        .post(updateTenant.url(props.tenant.id), {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => tenantForm.reset('image_file', 'signature_file'),
        });
}

const tenantErrors = computed(() => tenantForm.errors as Record<string, string>);
const domainError = (index: number): string | undefined => tenantErrors.value[`domains.${index}.domain`];

function pickTenantImage(event: Event, field: 'image_file' | 'signature_file'): void {
    tenantForm[field] = (event.target as HTMLInputElement).files?.[0] ?? null;
}
</script>

<template>
    <AdminLayout>
        <template #header>
            <PageHeader :title="entity.name" />
        </template>

        <div class="mx-auto max-w-6xl">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <BackLink :href="directory.url()" />
            </div>

            <div v-if="Object.keys(errors).length" class="mb-4 rounded-xl border border-red-100 bg-red-50 p-4 text-sm text-red-700" role="alert">
                {{ __('No se guardó: revisa los campos marcados en rojo.') }}
            </div>

            <form
                method="POST"
                enctype="multipart/form-data"
                class="grid grid-cols-1 items-start gap-6 lg:grid-cols-[22rem_1fr]"
                @submit.prevent="submit"
            >
                <div class="space-y-6">
                    <!-- Directory ------------------------------------------------- -->
                    <section class="card space-y-6" aria-labelledby="entity-identity">
                        <h2 id="entity-identity" class="sr-only">{{ __('Datos de la entidad') }}</h2>

                        <div class="flex flex-col items-center text-center">
                            <button
                                type="button"
                                :class="['group relative flex h-40 w-40 items-center justify-center overflow-hidden rounded-[2rem] border-2 border-dashed transition focus:outline-none focus:ring-4 focus:ring-emerald-200', logoSrc(identity) ? 'border-transparent bg-white shadow-lg shadow-slate-200 ring-1 ring-slate-100' : 'border-emerald-200 bg-emerald-50/60 hover:border-emerald-400 hover:bg-emerald-50']"
                                @click="openPicker(identity, fields.name || __('la entidad'))"
                            >
                                <img v-if="logoSrc(identity)" :src="logoSrc(identity) ?? undefined" :alt="__('Logo de la entidad')" class="h-full w-full object-contain p-4">
                                <span v-else class="flex flex-col items-center gap-2 text-emerald-700">
                                    <span class="text-4xl font-extrabold tracking-tight">{{ fields.name ? initials(fields.name) : '' }}</span>
                                    <span v-show="!fields.name"><AdminIcon name="photo" class="h-7 w-7" /></span>
                                    <span class="text-xs font-semibold">{{ __('Elegir logo') }}</span>
                                </span>
                                <span v-show="logoSrc(identity)" class="absolute inset-0 flex items-center justify-center bg-slate-900/50 text-sm font-semibold text-white opacity-0 transition group-hover:opacity-100">{{ __('Cambiar logo') }}</span>
                            </button>

                            <input ref="fileInput" type="file" name="logo" accept="image/png,image/jpeg,image/webp" class="sr-only" tabindex="-1" @change="pickFile">

                            <p class="mt-3 min-h-4 text-xs text-slate-500">{{ logoSource(identity) || __('Elige uno de los logos de Clientes o sube una imagen.') }}</p>
                            <button v-show="logoSrc(identity)" type="button" class="mt-1 text-xs font-semibold text-red-600 hover:underline" @click="clearLogo(identity)">{{ __('Quitar logo') }}</button>
                            <InputError :message="errors.logo" class="mt-2" />
                            <InputError :message="errors.client_id" class="mt-2" />
                        </div>

                        <div>
                            <label for="name" class="field-label">{{ __('Nombre') }}</label>
                            <input id="name" v-model="fields.name" name="name" type="text" class="field-input" placeholder="Alcaldía de Cubarral" required>
                            <InputError :message="errors.name" class="mt-2" />
                        </div>

                        <div class="ams-only space-y-6">
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label for="slug" class="field-label">{{ __('Slug') }}</label>
                                    <input id="slug" v-model="fields.slug" type="text" class="field-input" required>
                                    <InputError :message="errors.slug" class="mt-2" />
                                </div>
                                <div>
                                    <label for="code" class="field-label">{{ __('Código') }}</label>
                                    <input id="code" v-model="fields.code" type="text" class="field-input">
                                    <InputError :message="errors.code" class="mt-2" />
                                </div>
                            </div>

                            <div>
                                <label for="subdomain" class="field-label">{{ __('Subdominio') }}</label>
                                <input id="subdomain" v-model="fields.subdomain" type="text" class="field-input" autocapitalize="off" spellcheck="false">
                                <p class="mt-1 text-xs text-slate-500">
                                    {{ tenant ? __('Con un tenant, es uno de sus dominios (si se deja vacío, se toma del tenant).') : __('Un solo subdominio para Financiero y AMS.') }}
                                </p>
                                <InputError :message="errors.subdomain" class="mt-2" />
                            </div>

                            <div>
                                <label for="entity_level_id" class="field-label">{{ __('Nivel') }}</label>
                                <select id="entity_level_id" v-model="fields.entity_level_id" class="field-input">
                                    <option :value="null">{{ __('Sin nivel') }}</option>
                                    <option v-for="level in levels" :key="level.id" :value="level.id">{{ level.name }}</option>
                                </select>
                                <InputError :message="errors.entity_level_id" class="mt-2" />
                            </div>

                            <div>
                                <label for="parent_id" class="field-label">{{ __('Entidad padre') }}</label>
                                <select id="parent_id" v-model="fields.parent_id" class="field-input">
                                    <option :value="null">{{ __('Ninguna') }}</option>
                                    <option v-for="parent in parents" :key="parent.id" :value="parent.id">{{ parent.name }}</option>
                                </select>
                                <InputError :message="errors.parent_id" class="mt-2" />
                            </div>

                            <div class="space-y-2">
                                <label class="flex items-center gap-2 text-sm text-slate-700">
                                    <input v-model="fields.is_active" type="checkbox" class="h-4 w-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                                    {{ __('Activa') }}
                                </label>
                                <label class="flex items-center gap-2 text-sm text-slate-700">
                                    <input v-model="fields.is_listed" type="checkbox" class="h-4 w-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                                    {{ __('Listada en el directorio del sitio') }}
                                </label>
                                <p class="text-xs text-slate-500">{{ __('La página Entidades del sitio muestra las entidades activas y listadas.') }}</p>
                                <InputError :message="errors.is_listed" class="mt-2" />
                            </div>
                        </div>

                        <div class="flex flex-col gap-2 border-t border-slate-100 pt-6">
                            <button type="submit" class="btn-primary w-full" :disabled="processing">{{ __('Guardar cambios') }}</button>
                            <button v-if="can('entities.delete')" type="button" class="rounded-xl px-4 py-2.5 text-sm font-semibold text-red-600 transition hover:bg-red-50" @click="deleteModal?.open(destroy.url(entity.id))">
                                {{ __('Eliminar entidad') }}
                            </button>
                        </div>
                    </section>

                    <!-- Integrations (tenant) ------------------------------------- -->
                    <section v-if="integrations" class="card ams-only space-y-4" aria-labelledby="entity-integrations">
                        <h2 id="entity-integrations" class="text-sm font-bold uppercase tracking-wide text-slate-500">{{ __('Integraciones') }}</h2>

                        <div class="flex items-start gap-3">
                            <span class="icon-tile h-10 w-10 shrink-0"><AdminIcon name="credit-card" class="h-5 w-5" /></span>
                            <div class="min-w-0 text-sm">
                                <p class="font-semibold text-slate-900">{{ __('Pagos electrónicos') }}</p>
                                <p v-if="integrations.paymentSettings" class="text-slate-500">
                                    {{ integrations.paymentSettings.total ? __(':total configuración(es), :active activa(s)', { total: integrations.paymentSettings.total, active: integrations.paymentSettings.active }) : __('Sin configurar') }}
                                </p>
                                <p v-else class="text-amber-700">{{ __('No se pudo leer la base de datos del tenant.') }}</p>
                                <Link v-if="can('electronic-payment-settings.view')" :href="paymentSettingsIndex.url()" class="link-arrow mt-1 text-xs">{{ __('Ver pagos electrónicos') }}</Link>
                            </div>
                        </div>

                        <div class="flex items-start gap-3">
                            <span class="icon-tile h-10 w-10 shrink-0"><AdminIcon name="arrows-right-left" class="h-5 w-5" /></span>
                            <div class="min-w-0 text-sm">
                                <p class="font-semibold text-slate-900">{{ __('Puente Financiero') }}</p>
                                <p class="text-slate-500">
                                    {{ integrations.financiero.hasApiToken ? __('Token de AMS a Financiero guardado') : __('Sin token de AMS a Financiero') }}
                                    · {{ integrations.financiero.hasServiceToken ? __('token de servicio emitido') : __('sin token de servicio') }}
                                </p>
                                <Link v-if="can('financiero-bridge.view')" :href="bridgeIndex.url()" class="link-arrow mt-1 text-xs">{{ __('Ver puente Financiero') }}</Link>
                            </div>
                        </div>
                    </section>
                </div>

                <div class="space-y-6">
                    <!-- Other links (entity_links) ---------------------------------- -->
                    <section class="card p-0" aria-labelledby="entity-links">
                        <header class="flex flex-wrap items-end justify-between gap-3 border-b border-slate-100 px-6 py-5">
                            <div>
                                <h2 id="entity-links" class="text-lg font-bold text-slate-900">
                                    {{ __('Enlaces') }}
                                    <span class="ml-1 rounded-full bg-emerald-50 px-2 py-0.5 align-middle text-xs font-bold text-emerald-700">{{ rows.length }}</span>
                                </h2>
                                <p class="mt-1 text-sm text-slate-500">{{ __('Cada uno aparece como un acceso en el Directorio de entidades: sitio web, sede electrónica, PQRS…') }}</p>
                            </div>
                            <button type="button" class="btn-secondary !px-4 !py-2" @click="addRow()">
                                <AdminIcon name="plus" class="h-4 w-4" />
                                {{ __('Agregar enlace') }}
                            </button>
                        </header>

                        <ol class="divide-y divide-slate-100">
                            <li v-for="(row, index) in rows" :key="row.uid" class="group/row flex gap-4 px-6 py-5 transition hover:bg-slate-50/70">
                                <!-- Logo: a client's logo -->
                                <div class="flex w-16 shrink-0 flex-col items-center gap-1">
                                    <button
                                        type="button"
                                        :class="['group/logo relative flex h-16 w-16 items-center justify-center overflow-hidden rounded-2xl transition focus:outline-none focus:ring-4 focus:ring-emerald-200', logoSrc(row) ? 'bg-white ring-1 ring-slate-200' : 'bg-emerald-100 text-emerald-700 hover:bg-emerald-200']"
                                        :title="logoSource(row) || __('Elegir logo')"
                                        @click="openPicker(row, row.name || __('el enlace'))"
                                    >
                                        <img v-if="logoSrc(row)" :src="logoSrc(row) ?? undefined" :alt="__('Logo de :name', { name: row.name })" class="h-full w-full object-contain p-1.5">
                                        <span v-else class="text-lg font-extrabold">{{ initials(row.name) }}</span>
                                        <span class="absolute inset-x-0 bottom-0 bg-slate-900/60 py-0.5 text-center text-[10px] font-semibold text-white opacity-0 transition group-hover/logo:opacity-100">{{ __('Logo') }}</span>
                                    </button>
                                    <button v-show="logoSrc(row)" type="button" class="text-[11px] font-semibold text-red-600 hover:underline" @click="clearLogo(row)">{{ __('Quitar') }}</button>
                                </div>

                                <!-- Fields -->
                                <div class="grid min-w-0 flex-1 grid-cols-1 gap-3 sm:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
                                    <div>
                                        <label :for="`link-name-${row.uid}`" class="mb-1 block text-xs font-semibold text-slate-500">{{ __('Nombre') }}</label>
                                        <input :id="`link-name-${row.uid}`" v-model="row.name" data-row-name type="text" class="field-input !py-2.5" placeholder="Sitio web" required>
                                    </div>
                                    <div>
                                        <label :for="`link-href-${row.uid}`" class="mb-1 block text-xs font-semibold text-slate-500">{{ __('Enlace') }}</label>
                                        <input :id="`link-href-${row.uid}`" v-model="row.href" type="text" inputmode="url" autocapitalize="off" spellcheck="false" class="field-input !py-2.5" placeholder="cubarral-meta.gov.co" required>
                                    </div>
                                    <ul v-if="rowErrors(index).length" class="space-y-0.5 text-sm text-red-600 sm:col-span-2">
                                        <li v-for="message in rowErrors(index)" :key="message">{{ message }}</li>
                                    </ul>
                                </div>

                                <!-- Row actions -->
                                <div class="flex shrink-0 flex-col items-center justify-center gap-0.5 sm:flex-row sm:self-center">
                                    <button type="button" :disabled="index === 0" class="btn-icon disabled:pointer-events-none disabled:opacity-30" :title="__('Subir')" @click="moveRow(index, -1)">
                                        <AdminIcon name="arrow-up" class="h-4 w-4" />
                                        <span class="sr-only">{{ __('Subir') }}</span>
                                    </button>
                                    <button type="button" :disabled="index === rows.length - 1" class="btn-icon disabled:pointer-events-none disabled:opacity-30" :title="__('Bajar')" @click="moveRow(index, 1)">
                                        <AdminIcon name="arrow-down" class="h-4 w-4" />
                                        <span class="sr-only">{{ __('Bajar') }}</span>
                                    </button>
                                    <button type="button" class="btn-icon-delete" :title="__('Quitar enlace')" @click="removeRow(index)">
                                        <AdminIcon name="trash" class="h-4 w-4" />
                                        <span class="sr-only">{{ __('Quitar enlace') }}</span>
                                    </button>
                                </div>
                            </li>
                        </ol>

                        <div v-show="rows.length === 0" class="flex flex-col items-center px-6 py-14 text-center">
                            <span class="icon-tile h-14 w-14">
                                <AdminIcon name="link" class="h-7 w-7" />
                            </span>
                            <p class="mt-4 font-semibold text-slate-900">{{ __('Todavía no hay enlaces') }}</p>
                            <p class="mt-1 max-w-sm text-sm text-slate-500">{{ __('Agrega los otros sistemas de la entidad que se mostrarán en los directorios.') }}</p>
                        </div>

                        <footer v-show="availableSuggestions.length" class="border-t border-slate-100 bg-slate-50/60 px-6 py-4">
                            <p class="text-xs font-semibold text-slate-500">{{ __('Agregar rápido') }}</p>
                            <div class="mt-2 flex flex-wrap gap-2">
                                <button v-for="suggestion in availableSuggestions" :key="suggestion" type="button" class="inline-flex items-center gap-1 rounded-full border border-slate-200 bg-white px-3 py-1 text-xs font-semibold text-slate-600 transition hover:border-emerald-300 hover:bg-emerald-50 hover:text-emerald-700" @click="addRow(suggestion)">
                                    <AdminIcon name="plus" class="h-3 w-3" />
                                    <span>{{ suggestion }}</span>
                                </button>
                            </div>
                        </footer>
                    </section>

                    <!-- Accesses built from the subdomain (read-only) ----------------- -->
                    <section class="card ams-only" aria-labelledby="entity-accesses">
                        <h2 id="entity-accesses" class="text-lg font-bold text-slate-900">{{ __('Accesos') }}</h2>
                        <p class="mt-1 text-sm text-slate-500">{{ __('Se construyen con el subdominio y los portales guardados; cambian al guardar.') }}</p>
                        <dl class="mt-4 divide-y divide-slate-100">
                            <div v-for="access in accesses" :key="access.label" class="flex flex-col gap-1 py-3 sm:flex-row sm:items-center sm:justify-between">
                                <dt>
                                    <span class="block text-sm font-semibold text-slate-900">{{ access.label }}</span>
                                    <span class="block text-xs text-slate-500">{{ access.detail }}</span>
                                </dt>
                                <dd class="min-w-0 text-sm">
                                    <a v-if="access.url" :href="access.url" target="_blank" rel="noopener" class="break-all font-semibold text-emerald-700 hover:underline">{{ access.url }}</a>
                                    <span v-else class="text-slate-400">{{ access.missing }}</span>
                                </dd>
                            </div>
                        </dl>
                    </section>

                    <!-- AMS: tenant, domains, portals, modules -------------------- -->
                    <section class="card ams-only space-y-6" aria-labelledby="entity-ams">
                        <div>
                            <h2 id="entity-ams" class="text-lg font-bold text-slate-900">AMS</h2>
                            <p class="mt-1 text-sm text-slate-500">{{ __('El tenant es la instalación de AMS de la entidad: su base de datos, sus dominios y sus portales.') }}</p>
                        </div>

                        <!-- With a tenant: its name and domains, saved apart. -->
                        <div v-if="tenant" class="rounded-2xl border border-slate-200 p-4">
                            <div class="grid gap-3 sm:grid-cols-2">
                                <div>
                                    <label for="tenant_name" class="field-label">{{ __('Nombre del tenant') }}</label>
                                    <input id="tenant_name" v-model="tenantForm.name" type="text" class="field-input" @keydown.enter.prevent="saveTenant">
                                    <InputError :message="tenantForm.errors.name" class="mt-2" />
                                </div>
                                <div>
                                    <span class="field-label">{{ __('Identificador') }}</span>
                                    <p class="mt-2 break-all font-mono text-xs text-slate-500">{{ tenant.id }}</p>
                                </div>
                            </div>

                            <p class="mt-4 field-label">{{ __('Dominios') }}</p>
                            <ul class="space-y-2">
                                <li v-for="(domain, index) in tenantForm.domains" :key="index">
                                    <div class="flex gap-2">
                                        <input v-model="domain.domain" type="text" class="field-input !py-2" :aria-label="__('Dominio')" autocapitalize="off" spellcheck="false" @keydown.enter.prevent="saveTenant">
                                        <button type="button" class="btn-icon-delete" :title="__('Quitar dominio')" :disabled="tenantForm.domains.length === 1" @click="tenantForm.domains.splice(index, 1)">
                                            <AdminIcon name="trash" class="h-4 w-4" />
                                            <span class="sr-only">{{ __('Quitar dominio') }}</span>
                                        </button>
                                    </div>
                                    <InputError :message="domainError(index)" class="mt-1" />
                                </li>
                            </ul>
                            <InputError :message="tenantForm.errors.domains" class="mt-2" />
                            <p class="mt-2 text-xs text-slate-500">{{ __('Un subdominio (cubarral) responde en :suffix; un dominio completo responde tal cual. Si el subdominio de la entidad deja de estar entre los dominios, se cambia por el primero libre.', { suffix: domainSuffix ?? '' }) }}</p>

                            <!-- Until tenant-settings is on: the business data and PDF images, as main's tenant form had them. -->
                            <div v-if="managesEntitySettings" class="mt-6 border-t border-slate-200 pt-4">
                                <p class="field-label">{{ __('Datos de la entidad') }}</p>
                                <p class="mb-3 text-xs text-slate-500">{{ __('Encabezado de los documentos PDF y datos de contacto. Cuando la entidad active sus datos propios, su personal los edita en Office.') }}</p>
                                <div class="grid gap-3 sm:grid-cols-2">
                                    <div v-for="field in businessFields" :key="field">
                                        <label :for="`tenant_${field}`" class="field-label">{{ __(businessLabels[field]) }}</label>
                                        <input :id="`tenant_${field}`" v-model="tenantForm.settings[field]" :type="field === 'email' ? 'email' : field === 'website' ? 'url' : 'text'" class="field-input">
                                        <InputError :message="tenantErrors[field]" class="mt-2" />
                                    </div>
                                </div>

                                <div class="mt-4 grid gap-3 sm:grid-cols-2">
                                    <div>
                                        <label for="tenant_image_file" class="field-label">{{ __('Logo de los documentos') }}</label>
                                        <img v-if="tenant.images?.logo" :src="tenant.images.logo" alt="" class="mb-2 h-16 w-auto rounded border border-slate-200 bg-white object-contain p-1">
                                        <input id="tenant_image_file" type="file" accept="image/png,image/jpeg" class="field-file" @change="pickTenantImage($event, 'image_file')">
                                        <InputError :message="tenantErrors.image_file" class="mt-2" />
                                    </div>
                                    <div>
                                        <label for="tenant_signature_file" class="field-label">{{ __('Firma de los documentos') }}</label>
                                        <img v-if="tenant.images?.signature" :src="tenant.images.signature" alt="" class="mb-2 h-16 w-auto rounded border border-slate-200 bg-white object-contain p-1">
                                        <input id="tenant_signature_file" type="file" accept="image/png,image/jpeg" class="field-file" @change="pickTenantImage($event, 'signature_file')">
                                        <InputError :message="tenantErrors.signature_file" class="mt-2" />
                                    </div>
                                </div>
                            </div>

                            <div class="mt-4 flex flex-wrap justify-between gap-2">
                                <button type="button" class="btn-secondary !px-4 !py-2" @click="addDomain">
                                    <AdminIcon name="plus" class="h-4 w-4" />
                                    {{ __('Agregar dominio') }}
                                </button>
                                <button type="button" class="btn-primary !px-4 !py-2" :disabled="tenantForm.processing" @click="saveTenant">{{ __('Guardar tenant') }}</button>
                            </div>
                        </div>

                        <!-- Without a tenant: attach one or create it on save. -->
                        <fieldset v-else class="space-y-3">
                            <legend class="field-label">{{ __('Tenant') }}</legend>
                            <label class="flex gap-3 rounded-xl border border-slate-200 p-3 text-sm">
                                <input v-model="fields.tenant_mode" type="radio" value="none" class="mt-1">
                                <span><span class="font-semibold text-slate-900">{{ __('Sin tenant') }}</span><span class="block text-slate-500">{{ __('La entidad solo aparece en los directorios; sus portales quedan apagados.') }}</span></span>
                            </label>
                            <label :class="['flex gap-3 rounded-xl border border-slate-200 p-3 text-sm', tenants.length ? '' : 'opacity-50']">
                                <input v-model="fields.tenant_mode" type="radio" value="existing" class="mt-1" :disabled="!tenants.length">
                                <span><span class="font-semibold text-slate-900">{{ __('Ligar un tenant existente') }}</span><span class="block text-slate-500">{{ tenants.length ? __('Para un tenant que aún no tiene entidad. La entidad toma su subdominio.') : __('No hay tenants libres.') }}</span></span>
                            </label>
                            <label class="flex gap-3 rounded-xl border border-slate-200 p-3 text-sm">
                                <input v-model="fields.tenant_mode" type="radio" value="new" class="mt-1">
                                <span><span class="font-semibold text-slate-900">{{ __('Crear un tenant nuevo') }}</span><span class="block text-slate-500">{{ __('Al guardar, AMS crea la base de datos y responde en el subdominio de la entidad (:host).', { host: `${fields.subdomain || 'subdominio'}.${domainSuffix ?? ''}` }) }}</span></span>
                            </label>
                            <div v-if="fields.tenant_mode === 'existing'">
                                <label for="tenant_id" class="field-label">{{ __('Tenant') }}</label>
                                <select id="tenant_id" v-model="fields.tenant_id" class="field-input">
                                    <option :value="null" disabled>{{ __('Seleccione un tenant') }}</option>
                                    <option v-for="option in tenants" :key="option.id" :value="option.id">{{ option.name }}</option>
                                </select>
                            </div>
                            <InputError :message="errors.tenant_id ?? errors.tenant_mode" class="mt-2" />
                        </fieldset>

                        <div>
                            <p class="field-label">{{ __('Portales') }}</p>
                            <p v-if="!hasTenant" class="mb-2 text-xs text-slate-500">{{ __('Los portales necesitan un tenant.') }}</p>
                            <div class="grid gap-2 sm:grid-cols-2">
                                <label :class="['flex items-center gap-2 rounded-xl border border-slate-200 p-3 text-sm text-slate-700', hasTenant ? '' : 'opacity-50']">
                                    <input v-model="fields.is_counter_enabled" type="checkbox" class="h-4 w-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500" :disabled="!hasTenant">
                                    {{ __('Pagos y consultas (Counter)') }}
                                </label>
                                <label :class="['flex items-center gap-2 rounded-xl border border-slate-200 p-3 text-sm text-slate-700', hasTenant ? '' : 'opacity-50']">
                                    <input v-model="fields.is_office_enabled" type="checkbox" class="h-4 w-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500" :disabled="!hasTenant">
                                    {{ __('Acceso funcionarios (Office)') }}
                                </label>
                            </div>
                            <InputError :message="errors.is_office_enabled ?? errors.is_counter_enabled" class="mt-2" />
                        </div>

                        <div>
                            <p class="field-label">{{ __('Módulos de Office') }}</p>
                            <div class="grid gap-2 sm:grid-cols-2">
                                <label v-for="module in availableModules" :key="module.value" class="flex items-center gap-2 rounded-xl border border-slate-200 p-3 text-sm text-slate-700">
                                    <input v-model="fields.modules" type="checkbox" class="h-4 w-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500" :value="module.value">
                                    {{ module.label }}
                                </label>
                            </div>
                            <InputError :message="errors.modules" class="mt-2" />
                        </div>

                        <div class="flex justify-end border-t border-slate-100 pt-4">
                            <button type="submit" class="btn-primary !px-4 !py-2" :disabled="processing">{{ __('Guardar cambios') }}</button>
                        </div>
                    </section>
                </div>
            </form>

            <LogoPicker
                :open="picker.open"
                :label="picker.label"
                :clients="clients"
                :selected-client-id="picker.target?.clientId ?? null"
                :own-name="picker.target && picker.target !== identity ? (picker.target as LinkRow).name : fields.name"
                :context-name="fields.name"
                :allow-upload="picker.target === identity"
                @choose="chooseClient"
                @upload="chooseUpload"
                @close="picker.open = false"
            />
        </div>

        <DeleteModal ref="deleteModal" :title="__('¿Eliminar esta entidad?')" :text="__('Se eliminarán también sus enlaces y su logo; sus dependencias quedan sin entidad padre y su tenant AMS no se borra. Esta acción no se puede deshacer.')" />
    </AdminLayout>
</template>
