<script setup lang="ts">
/**
 * The entity creation wizard: seven steps, nothing saved until the last one
 * is confirmed. It can create the entity's AMS tenant at the same time.
 * Errors from the server reopen the first step that has one.
 */
import { Link, useForm } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { index as directory } from '@/actions/App/Http/Controllers/EntityDirectoryController';
import { store } from '@/actions/App/Http/Controllers/EntityController';
import AdminIcon from '@/admin/components/AdminIcon.vue';
import LogoPicker from '@/admin/components/LogoPicker.vue';
import PageHeader from '@/admin/components/PageHeader.vue';
import InputError from '@/admin/components/form/InputError.vue';
import AdminLayout from '@/admin/layouts/AdminLayout.vue';
import { initials } from '@/admin/lib/entity-names';
import type { EntityFormOptions, LogoClient, TenantMode } from '@/admin/types/EntityFormOptions';

type StepKey = 'intro' | 'identity' | 'hierarchy' | 'tenant' | 'portals' | 'branding' | 'review';

const props = defineProps<EntityFormOptions & { domainSuffix: string | null; financieroDomain: string | null; clients: LogoClient[] }>();

const form = useForm<{
    tenant_mode: TenantMode;
    tenant_id: string | null;
    parent_id: string | null;
    entity_level_id: number | null;
    name: string;
    slug: string;
    subdomain: string;
    code: string | null;
    is_active: boolean;
    is_listed: boolean;
    is_office_enabled: boolean;
    is_counter_enabled: boolean;
    logo: File | null;
    client_id: number | null;
    modules: string[];
}>({
    tenant_mode: 'new',
    tenant_id: null,
    parent_id: null,
    entity_level_id: null,
    name: '',
    slug: '',
    subdomain: '',
    code: null,
    is_active: true,
    is_listed: false,
    is_office_enabled: true,
    is_counter_enabled: true,
    logo: null,
    client_id: null,
    modules: props.availableModules.map((module) => module.value),
});

const steps: { key: StepKey; title: string }[] = [
    { key: 'intro', title: 'Antes de empezar' },
    { key: 'identity', title: 'Identidad' },
    { key: 'hierarchy', title: 'Jerarquía' },
    { key: 'tenant', title: 'Tenant AMS' },
    { key: 'portals', title: 'Portales y módulos' },
    { key: 'branding', title: 'Logo' },
    { key: 'review', title: 'Revisión' },
];

/** Which step owns each validation error, so a rejected submit opens the right one. */
const errorSteps: [prefix: string, step: StepKey][] = [
    ['name', 'identity'],
    ['slug', 'identity'],
    ['subdomain', 'identity'],
    ['code', 'identity'],
    ['is_active', 'identity'],
    ['is_listed', 'identity'],
    ['parent_id', 'hierarchy'],
    ['entity_level_id', 'hierarchy'],
    ['tenant_mode', 'tenant'],
    ['tenant_id', 'tenant'],
    ['is_office_enabled', 'portals'],
    ['is_counter_enabled', 'portals'],
    ['modules', 'portals'],
    ['logo', 'branding'],
    ['client_id', 'branding'],
];

const currentIndex = ref(0);
const furthestIndex = ref(0);
const current = computed<StepKey>(() => steps[currentIndex.value]?.key ?? 'intro');

const slugTouched = ref(false);
const subdomainTouched = ref(false);

function slugify(value: string): string {
    return value
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');
}

watch(() => form.name, (name) => {
    if (!slugTouched.value) {
        form.slug = slugify(name);
    }
});

/** Only a new tenant needs a subdomain; an existing tenant brings its own and a directory-only entity may have none. */
watch([() => form.slug, () => form.tenant_mode], ([slug, mode]) => {
    if (!subdomainTouched.value) {
        form.subdomain = mode === 'new' ? slug.replace(/_/g, '-').replace(/^-+|-+$/g, '').slice(0, 63) : '';
    }
});

watch(() => form.tenant_mode, (mode, previous) => {
    if (mode === 'none') {
        form.is_office_enabled = false;
        form.is_counter_enabled = false;
    } else if (previous === 'none') {
        form.is_office_enabled = true;
        form.is_counter_enabled = true;
    }
});

const hasTenant = computed(() => form.tenant_mode === 'new' || (form.tenant_mode === 'existing' && !!form.tenant_id));

const slugIsValid = computed(() => /^[a-z0-9_-]+$/.test(form.slug));

/** A lowercase DNS label, as Entity::SUBDOMAIN_PATTERN. */
const subdomainIsValid = computed(() => /^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/.test(form.subdomain ?? ''));

const canAdvance = computed(() => {
    switch (current.value) {
        case 'identity':
            return form.name.trim() !== '' && slugIsValid.value && (!form.subdomain || subdomainIsValid.value);
        case 'tenant':
            return form.tenant_mode === 'none'
                || (form.tenant_mode === 'existing' && !!form.tenant_id)
                || (form.tenant_mode === 'new' && subdomainIsValid.value);
        default:
            return true;
    }
});

function goTo(stepIndex: number): void {
    if (stepIndex <= furthestIndex.value) {
        currentIndex.value = stepIndex;
    }
}

function next(): void {
    if (!canAdvance.value || currentIndex.value >= steps.length - 1) {
        return;
    }

    currentIndex.value++;
    furthestIndex.value = Math.max(furthestIndex.value, currentIndex.value);
}

function back(): void {
    if (currentIndex.value > 0) {
        currentIndex.value--;
    }
}

function stepHasErrors(step: StepKey): boolean {
    return Object.keys(form.errors).some((field) => errorSteps.some(([prefix, owner]) => owner === step && field.startsWith(prefix)));
}

function submit(): void {
    // Multipart drops an empty list: no module is sent as null.
    form.transform((data) => ({ ...data, modules: data.modules.length ? data.modules : null })).post(store.url(), {
        forceFormData: true,
        queryStringArrayFormat: 'indices',
        onError: () => {
            const firstWithErrors = steps.findIndex((step) => stepHasErrors(step.key));

            if (firstWithErrors !== -1) {
                currentIndex.value = firstWithErrors;
            }
        },
    });
}

// ---- Logo ---------------------------------------------------------------

const pickerOpen = ref(false);
const fileInput = ref<HTMLInputElement | null>(null);
const preview = ref<string | null>(null);
const chosenClient = computed(() => props.clients.find((client) => client.id === form.client_id) ?? null);
const logoSrc = computed(() => preview.value ?? chosenClient.value?.img ?? null);

function resetPreview(): void {
    if (preview.value) {
        URL.revokeObjectURL(preview.value);
    }

    preview.value = null;
    form.logo = null;

    if (fileInput.value) {
        fileInput.value.value = '';
    }
}

function chooseClient(client: LogoClient): void {
    resetPreview();
    form.client_id = client.id;
    pickerOpen.value = false;
}

function chooseUpload(): void {
    fileInput.value?.click();
    pickerOpen.value = false;
}

function pickFile(event: Event): void {
    const file = (event.target as HTMLInputElement).files?.[0];

    if (file) {
        if (preview.value) {
            URL.revokeObjectURL(preview.value);
        }

        form.logo = file;
        preview.value = URL.createObjectURL(file);
        form.client_id = null;
    }
}

function clearLogo(): void {
    resetPreview();
    form.client_id = null;
}

onBeforeUnmount(() => preview.value && URL.revokeObjectURL(preview.value));

// ---- Review -------------------------------------------------------------

const selectedParent = computed(() => props.parents.find((parent) => parent.id === form.parent_id)?.name ?? null);
const selectedLevel = computed(() => props.levels.find((level) => level.id === form.entity_level_id)?.name ?? null);
const selectedTenant = computed(() => props.tenants.find((tenant) => tenant.id === form.tenant_id)?.name ?? null);
const enabledModules = computed(() => props.availableModules.filter((module) => form.modules.includes(module.value)).map((module) => module.label));
const tenantHost = computed(() => `${form.subdomain || 'subdominio'}.${props.domainSuffix ?? ''}`);
const logoSummary = computed(() => (form.logo ? 'Imagen subida' : chosenClient.value ? `Logo de ${chosenClient.value.name}` : 'Sin logo (se muestran las iniciales)'));

/** What AMS does when the wizard is confirmed, in order. */
const plannedActions = computed(() => {
    const actions: string[] = [];

    if (form.tenant_mode === 'new') {
        actions.push(`Crear el tenant «${form.name}» con el dominio ${tenantHost.value}.`);
        actions.push('Crear la base de datos del tenant y ejecutar sus migraciones. En producción este paso corre en la cola y puede tardar unos minutos.');
        actions.push(`Guardar en el tenant los datos de la entidad, con «${form.name}» como nombre legal.`);
    }

    actions.push(`Crear la entidad «${form.name}» (${form.slug})${selectedParent.value ? ` dentro de ${selectedParent.value}` : ''}.`);

    if (form.tenant_mode === 'existing' && selectedTenant.value) {
        actions.push(`Ligarla al tenant existente «${selectedTenant.value}».`);
    }

    const portals = [form.is_counter_enabled && 'Pagos y consultas (Counter)', form.is_office_enabled && 'Acceso funcionarios (Office)'].filter(Boolean);
    actions.push(portals.length ? `Habilitar ${portals.join(' y ')}.` : 'Dejar los dos portales apagados.');
    actions.push(enabledModules.value.length ? `Activar ${enabledModules.value.length} módulo(s) de Office.` : 'No activar ningún módulo de Office.');

    return actions;
});

const checkbox = 'h-4 w-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500';
const option = 'flex cursor-pointer gap-3 rounded-2xl border p-4 text-sm transition';
const optionState = (active: boolean, disabled = false): string => (disabled
    ? 'cursor-not-allowed border-slate-200 opacity-50'
    : active ? 'border-emerald-400 bg-emerald-50/60 ring-1 ring-emerald-400' : 'border-slate-200 hover:border-emerald-200');
</script>

<template>
    <AdminLayout>
        <template #header>
            <PageHeader :title="__('Nueva entidad')" />
        </template>

        <div class="mx-auto max-w-6xl">
            <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-[16rem_1fr]">
                <!-- Steps -->
                <nav class="card p-3" :aria-label="__('Pasos')">
                    <ol class="space-y-1">
                        <li v-for="(step, stepIndex) in steps" :key="step.key">
                            <button
                                type="button"
                                :class="['flex w-full items-center gap-3 rounded-xl px-3 py-2 text-left text-sm font-semibold transition',
                                         stepIndex === currentIndex ? 'bg-emerald-50 text-emerald-700' : stepIndex <= furthestIndex ? 'text-slate-700 hover:bg-slate-50' : 'cursor-default text-slate-400']"
                                :aria-current="stepIndex === currentIndex ? 'step' : undefined"
                                :disabled="stepIndex > furthestIndex"
                                @click="goTo(stepIndex)"
                            >
                                <span :class="['flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs font-bold',
                                               stepIndex === currentIndex ? 'bg-emerald-600 text-white' : stepIndex < furthestIndex || (stepIndex <= furthestIndex && stepIndex !== currentIndex) ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-500']">
                                    {{ stepIndex + 1 }}
                                </span>
                                <span class="flex-1">{{ step.title }}</span>
                                <span v-if="stepHasErrors(step.key)" class="rounded-full bg-red-600 px-1.5 text-xs font-bold text-white" :title="__('Tiene errores')">!</span>
                            </button>
                        </li>
                    </ol>
                </nav>

                <form class="card" @submit.prevent>
                    <!-- Antes de empezar -->
                    <section v-if="current === 'intro'" class="space-y-4 text-sm leading-6 text-slate-600">
                        <h2 class="text-lg font-bold text-slate-900">Crear una entidad</h2>

                        <p>
                            Una <strong class="text-slate-900">entidad</strong> es una organización del directorio de IDEAL.10: una alcaldía, una
                            gobernación, una secretaría o un instituto descentralizado. Aparece en los directorios y puede
                            depender de otra entidad.
                        </p>

                        <p>
                            Un <strong class="text-slate-900">tenant</strong> es una instalación de AMS para esa entidad: su propia base de datos, su
                            subdominio, sus usuarios y sus datos de Tesorería. Una entidad puede existir solo en el directorio,
                            sin tenant, pero los portales necesitan uno:
                        </p>

                        <ul class="list-disc space-y-1 pl-5">
                            <li><strong class="text-slate-900">Acceso funcionarios (Office)</strong>: el portal de los funcionarios, en <code class="rounded bg-slate-100 px-1">/office</code> del subdominio.</li>
                            <li><strong class="text-slate-900">Pagos y consultas (Counter)</strong>: el portal de los ciudadanos (facturas, paz y salvos), en la raíz del subdominio.</li>
                        </ul>

                        <h3 class="pt-2 font-bold text-slate-900">Pasos</h3>
                        <ol class="list-decimal space-y-1 pl-5">
                            <li><strong class="text-slate-900">Identidad</strong>: nombre, slug (identificador en URLs), código y subdominio.</li>
                            <li><strong class="text-slate-900">Jerarquía</strong>: entidad padre y nivel, para ordenar el directorio.</li>
                            <li><strong class="text-slate-900">Tenant AMS</strong>: crear uno nuevo, ligar uno existente o no usar tenant.</li>
                            <li><strong class="text-slate-900">Portales y módulos</strong>: qué portales responden y qué módulos ve Office.</li>
                            <li><strong class="text-slate-900">Logo</strong>: una imagen o el logo de un cliente (opcional).</li>
                            <li><strong class="text-slate-900">Revisión</strong>: el resumen de lo que AMS va a hacer antes de confirmar.</li>
                        </ol>

                        <p class="rounded-xl bg-slate-50 p-3 text-xs text-slate-500">
                            Nada se guarda hasta confirmar en el último paso. Todo se puede cambiar después: la entidad, su tenant y sus
                            dominios en <strong>Directorio de entidades → Editar</strong>, y los datos de los documentos en
                            <strong>Office → Datos de la entidad</strong>.
                        </p>
                    </section>

                    <!-- Identidad -->
                    <section v-else-if="current === 'identity'" class="space-y-5">
                        <div>
                            <h2 class="text-lg font-bold text-slate-900">Identidad</h2>
                            <p class="mt-1 text-sm text-slate-500">
                                El nombre es el que ven los ciudadanos en el directorio. El slug se usa en URLs y debe ser único;
                                se propone a partir del nombre.
                            </p>
                        </div>

                        <div>
                            <label for="name" class="field-label">Nombre</label>
                            <input id="name" v-model="form.name" type="text" class="field-input" placeholder="Alcaldía de Cubarral" required>
                            <InputError :message="form.errors.name" class="mt-2" />
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label for="slug" class="field-label">Slug</label>
                                <input id="slug" v-model="form.slug" type="text" class="field-input" required @input="slugTouched = true">
                                <InputError :message="form.errors.slug ?? (form.slug && !slugIsValid ? 'Solo minúsculas, números, guiones y guiones bajos.' : undefined)" class="mt-2" />
                            </div>
                            <div>
                                <label for="code" class="field-label">Código <span class="font-normal text-slate-400">(opcional)</span></label>
                                <input id="code" v-model="form.code" type="text" class="field-input" placeholder="DANE, NIT u otro código interno">
                                <InputError :message="form.errors.code" class="mt-2" />
                            </div>
                        </div>

                        <div>
                            <label for="subdomain" class="field-label">Subdominio <span class="font-normal text-slate-400">(obligatorio con un tenant nuevo)</span></label>
                            <input id="subdomain" v-model="form.subdomain" type="text" class="field-input" autocapitalize="off" spellcheck="false" @input="subdomainTouched = true">
                            <InputError :message="form.errors.subdomain ?? (form.subdomain && !subdomainIsValid ? 'Solo minúsculas, números y guiones internos.' : undefined)" class="mt-2" />
                            <p class="mt-1 text-xs text-slate-500">
                                Un solo subdominio para todos los sistemas de la entidad: Financiero en
                                <code class="rounded bg-slate-100 px-1">{{ form.subdomain || 'subdominio' }}.{{ financieroDomain }}</code> y AMS en
                                <code class="rounded bg-slate-100 px-1">{{ tenantHost }}</code>. Con un tenant, es el subdominio del tenant.
                            </p>
                        </div>

                        <div class="space-y-2">
                            <label class="flex items-center gap-2 text-sm text-slate-700">
                                <input v-model="form.is_active" type="checkbox" :class="checkbox">
                                Activa
                            </label>
                            <label class="flex items-center gap-2 text-sm text-slate-700">
                                <input v-model="form.is_listed" type="checkbox" :class="checkbox">
                                Listada en el directorio del sitio
                            </label>
                            <p class="text-xs text-slate-500">La página Entidades del sitio muestra solo las entidades activas y listadas.</p>
                        </div>
                    </section>

                    <!-- Jerarquía -->
                    <section v-else-if="current === 'hierarchy'" class="space-y-5">
                        <div>
                            <h2 class="text-lg font-bold text-slate-900">Jerarquía</h2>
                            <p class="mt-1 text-sm text-slate-500">
                                La entidad padre agrupa dependencias (por ejemplo, una secretaría dentro de su gobernación). El
                                nivel clasifica la entidad; los niveles se administran en <strong>Niveles de entidad</strong>.
                                Ambos son opcionales.
                            </p>
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label for="parent_id" class="field-label">Entidad padre</label>
                                <select id="parent_id" v-model="form.parent_id" class="field-input">
                                    <option :value="null">Ninguna</option>
                                    <option v-for="parent in parents" :key="parent.id" :value="parent.id">{{ parent.name }}</option>
                                </select>
                                <InputError :message="form.errors.parent_id" class="mt-2" />
                            </div>
                            <div>
                                <label for="entity_level_id" class="field-label">Nivel</label>
                                <select id="entity_level_id" v-model="form.entity_level_id" class="field-input">
                                    <option :value="null">Sin nivel</option>
                                    <option v-for="level in levels" :key="level.id" :value="level.id">{{ level.name }}</option>
                                </select>
                                <InputError :message="form.errors.entity_level_id" class="mt-2" />
                            </div>
                        </div>
                    </section>

                    <!-- Tenant AMS -->
                    <section v-else-if="current === 'tenant'" class="space-y-5">
                        <div>
                            <h2 class="text-lg font-bold text-slate-900">Tenant AMS</h2>
                            <p class="mt-1 text-sm text-slate-500">Elija cómo usará AMS esta entidad. Un tenant solo puede pertenecer a una entidad.</p>
                        </div>

                        <div class="space-y-3">
                            <label :class="[option, optionState(form.tenant_mode === 'new')]">
                                <input v-model="form.tenant_mode" type="radio" value="new" class="mt-1">
                                <span>
                                    <span class="block font-semibold text-slate-900">Crear un tenant nuevo</span>
                                    <span class="block text-slate-500">AMS crea la base de datos, la migra y responde en un subdominio propio. Úselo para una entidad que empieza a usar AMS.</span>
                                </span>
                            </label>
                            <label :class="[option, optionState(form.tenant_mode === 'existing', !tenants.length)]">
                                <input v-model="form.tenant_mode" type="radio" value="existing" class="mt-1" :disabled="!tenants.length">
                                <span>
                                    <span class="block font-semibold text-slate-900">Ligar un tenant existente</span>
                                    <span class="block text-slate-500">
                                        Para un tenant que ya existe y aún no tiene entidad.
                                        <template v-if="!tenants.length">No hay tenants libres.</template>
                                    </span>
                                </span>
                            </label>
                            <label :class="[option, optionState(form.tenant_mode === 'none')]">
                                <input v-model="form.tenant_mode" type="radio" value="none" class="mt-1">
                                <span>
                                    <span class="block font-semibold text-slate-900">Sin tenant</span>
                                    <span class="block text-slate-500">La entidad solo aparece en el directorio; sus portales quedan apagados. Puede ligarle un tenant más adelante.</span>
                                </span>
                            </label>
                        </div>
                        <InputError :message="form.errors.tenant_mode" class="mt-2" />

                        <div v-if="form.tenant_mode === 'existing'">
                            <p class="mb-3 text-xs text-slate-500">
                                La entidad toma el subdominio del tenant; si escribió otro en <strong>Identidad</strong>, debe coincidir con el del tenant.
                            </p>
                            <label for="tenant_id" class="field-label">Tenant</label>
                            <select id="tenant_id" v-model="form.tenant_id" class="field-input">
                                <option :value="null" disabled>Seleccione un tenant</option>
                                <option v-for="tenant in tenants" :key="tenant.id" :value="tenant.id">{{ tenant.name }}</option>
                            </select>
                            <InputError :message="form.errors.tenant_id" class="mt-2" />
                        </div>

                        <div v-else-if="form.tenant_mode === 'new'" class="space-y-3">
                            <div>
                                <label for="tenant_subdomain" class="field-label">Subdominio</label>
                                <div class="flex items-stretch">
                                    <input id="tenant_subdomain" v-model="form.subdomain" type="text" class="field-input rounded-r-none" required autocapitalize="off" spellcheck="false" @input="subdomainTouched = true">
                                    <span class="flex items-center rounded-r-xl border border-l-0 border-slate-200 bg-slate-50 px-3 text-sm text-slate-500">.{{ domainSuffix }}</span>
                                </div>
                                <InputError :message="form.errors.subdomain ?? (form.subdomain && !subdomainIsValid ? 'Solo minúsculas, números y guiones internos.' : undefined)" class="mt-2" />
                                <p class="mt-1 text-xs text-slate-500">
                                    Es el subdominio de la entidad. Pagos y consultas responderá en <code class="rounded bg-slate-100 px-1">{{ tenantHost }}</code> y Acceso funcionarios en
                                    <code class="rounded bg-slate-100 px-1">{{ tenantHost }}/office</code>.
                                </p>
                            </div>

                            <p class="rounded-xl bg-slate-50 p-3 text-xs text-slate-500">
                                El tenant toma el nombre de la entidad. Los datos que aparecen en los documentos (nombre
                                legal, NIT, contacto, logo y firma) los completan los funcionarios de la entidad en
                                <strong>Office → Datos de la entidad</strong>.
                            </p>
                        </div>
                    </section>

                    <!-- Portales y módulos -->
                    <section v-else-if="current === 'portals'" class="space-y-5">
                        <div>
                            <h2 class="text-lg font-bold text-slate-900">Portales y módulos</h2>
                            <p class="mt-1 text-sm text-slate-500">
                                Un portal apagado responde 404 en el subdominio; las APIs (webhooks de pago, Financiero) siguen
                                funcionando. Los módulos controlan qué secciones aparecen en la navegación de Office.
                            </p>
                        </div>

                        <p v-if="!hasTenant" class="rounded-xl border border-slate-200 bg-slate-50 p-3 text-sm text-slate-600">
                            Esta entidad no tendrá tenant, así que sus portales quedan apagados.
                        </p>

                        <div class="grid gap-2 sm:grid-cols-2">
                            <label :class="['flex items-center gap-2 rounded-xl border border-slate-200 p-3 text-sm text-slate-700', hasTenant ? '' : 'opacity-50']">
                                <input v-model="form.is_counter_enabled" type="checkbox" :class="checkbox" :disabled="!hasTenant">
                                Pagos y consultas (Counter)
                            </label>
                            <label :class="['flex items-center gap-2 rounded-xl border border-slate-200 p-3 text-sm text-slate-700', hasTenant ? '' : 'opacity-50']">
                                <input v-model="form.is_office_enabled" type="checkbox" :class="checkbox" :disabled="!hasTenant">
                                Acceso funcionarios (Office)
                            </label>
                        </div>
                        <InputError :message="form.errors.is_office_enabled ?? form.errors.is_counter_enabled" class="mt-2" />

                        <div>
                            <h3 class="field-label">Módulos de Office</h3>
                            <div class="grid gap-2 sm:grid-cols-2">
                                <label v-for="module in availableModules" :key="module.value" class="flex items-center gap-2 rounded-xl border border-slate-200 p-3 text-sm text-slate-700">
                                    <input v-model="form.modules" type="checkbox" :class="checkbox" :value="module.value">
                                    {{ module.label }}
                                </label>
                            </div>
                            <InputError :message="form.errors.modules" class="mt-2" />
                        </div>
                    </section>

                    <!-- Logo -->
                    <section v-else-if="current === 'branding'" class="space-y-5">
                        <div>
                            <h2 class="text-lg font-bold text-slate-900">Logo</h2>
                            <p class="mt-1 text-sm text-slate-500">
                                El logo aparece en los directorios. Elija uno de los logos de Clientes o suba una imagen (JPG, PNG o WEBP, hasta 2 MB).
                                Puede dejar este paso vacío: se muestran las iniciales.
                            </p>
                        </div>

                        <div class="flex flex-col items-center text-center">
                            <button
                                type="button"
                                :class="['group relative flex h-40 w-40 items-center justify-center overflow-hidden rounded-[2rem] border-2 border-dashed transition focus:outline-none focus:ring-4 focus:ring-emerald-200', logoSrc ? 'border-transparent bg-white shadow-lg shadow-slate-200 ring-1 ring-slate-100' : 'border-emerald-200 bg-emerald-50/60 hover:border-emerald-400 hover:bg-emerald-50']"
                                @click="pickerOpen = true"
                            >
                                <img v-if="logoSrc" :src="logoSrc" alt="Logo de la entidad" class="h-full w-full object-contain p-4">
                                <span v-else class="flex flex-col items-center gap-2 text-emerald-700">
                                    <span class="text-4xl font-extrabold tracking-tight">{{ form.name ? initials(form.name) : '' }}</span>
                                    <span v-show="!form.name"><AdminIcon name="photo" class="h-7 w-7" /></span>
                                    <span class="text-xs font-semibold">Elegir logo</span>
                                </span>
                            </button>
                            <input ref="fileInput" type="file" accept="image/png,image/jpeg,image/webp" class="sr-only" tabindex="-1" @change="pickFile">
                            <p class="mt-3 min-h-4 text-xs text-slate-500">{{ logoSummary }}</p>
                            <button v-show="logoSrc" type="button" class="mt-1 text-xs font-semibold text-red-600 hover:underline" @click="clearLogo">Quitar logo</button>
                            <InputError :message="form.errors.logo ?? form.errors.client_id" class="mt-2" />
                        </div>
                    </section>

                    <!-- Revisión -->
                    <section v-else-if="current === 'review'" class="space-y-5">
                        <h2 class="text-lg font-bold text-slate-900">Revisión</h2>

                        <dl class="divide-y divide-slate-100 rounded-2xl border border-slate-200 text-sm">
                            <div class="grid gap-1 px-4 py-3 sm:grid-cols-[10rem_1fr]">
                                <dt class="font-semibold text-slate-500">Nombre</dt>
                                <dd class="text-slate-900">{{ form.name }} <code class="rounded bg-slate-100 px-1">{{ form.slug }}</code><span v-if="form.code"> · {{ form.code }}</span></dd>
                            </div>
                            <div class="grid gap-1 px-4 py-3 sm:grid-cols-[10rem_1fr]">
                                <dt class="font-semibold text-slate-500">Subdominio</dt>
                                <dd class="text-slate-900"><code v-if="form.subdomain" class="rounded bg-slate-100 px-1">{{ form.subdomain }}</code><template v-else>{{ form.tenant_mode === 'existing' ? 'El del tenant' : 'Sin subdominio' }}</template></dd>
                            </div>
                            <div class="grid gap-1 px-4 py-3 sm:grid-cols-[10rem_1fr]">
                                <dt class="font-semibold text-slate-500">Estado</dt>
                                <dd class="text-slate-900">{{ form.is_active ? 'Activa' : 'Inactiva' }} · {{ form.is_listed ? 'Listada en el directorio' : 'Fuera del directorio' }}</dd>
                            </div>
                            <div class="grid gap-1 px-4 py-3 sm:grid-cols-[10rem_1fr]">
                                <dt class="font-semibold text-slate-500">Jerarquía</dt>
                                <dd class="text-slate-900">{{ selectedParent ?? 'Sin entidad padre' }} · {{ selectedLevel ?? 'Sin nivel' }}</dd>
                            </div>
                            <div class="grid gap-1 px-4 py-3 sm:grid-cols-[10rem_1fr]">
                                <dt class="font-semibold text-slate-500">Tenant</dt>
                                <dd class="text-slate-900">
                                    <template v-if="form.tenant_mode === 'new'">Nuevo, en <code class="rounded bg-slate-100 px-1">{{ tenantHost }}</code></template>
                                    <template v-else-if="form.tenant_mode === 'existing'">{{ selectedTenant }}</template>
                                    <template v-else>Sin tenant</template>
                                </dd>
                            </div>
                            <div class="grid gap-1 px-4 py-3 sm:grid-cols-[10rem_1fr]">
                                <dt class="font-semibold text-slate-500">Módulos</dt>
                                <dd class="text-slate-900">{{ enabledModules.join(', ') || 'Ninguno' }}</dd>
                            </div>
                            <div class="grid gap-1 px-4 py-3 sm:grid-cols-[10rem_1fr]">
                                <dt class="font-semibold text-slate-500">Logo</dt>
                                <dd class="text-slate-900">{{ logoSummary }}</dd>
                            </div>
                        </dl>

                        <div>
                            <h3 class="font-bold text-slate-900">Al confirmar, AMS va a:</h3>
                            <ol class="mt-2 list-decimal space-y-1 pl-5 text-sm text-slate-600">
                                <li v-for="action in plannedActions" :key="action">{{ action }}</li>
                            </ol>
                        </div>

                        <div>
                            <h3 class="font-bold text-slate-900">Después</h3>
                            <ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-slate-600">
                                <li v-if="form.tenant_mode === 'new'">Pedir a la entidad que complete sus datos, el logo y la firma de los documentos en <strong>Office → Datos de la entidad</strong>.</li>
                                <li v-if="hasTenant">Crear los usuarios de Office de la entidad.</li>
                                <li v-if="hasTenant">Si la entidad trabajaba en Financiero, migrar sus datos con los comandos <code class="rounded bg-slate-100 px-1">dfu:</code>.</li>
                                <li>Agregar sus otros enlaces (sitio web, sede electrónica…) en la página de la entidad.</li>
                            </ul>
                        </div>

                        <p v-if="form.hasErrors" class="rounded-xl border border-red-100 bg-red-50 p-4 text-sm text-red-700" role="alert">
                            Revise los pasos marcados con <span class="rounded-full bg-red-600 px-1.5 text-xs font-bold text-white">!</span>.
                        </p>
                    </section>

                    <div class="mt-6 flex flex-wrap items-center gap-2 border-t border-slate-100 pt-5">
                        <Link :href="directory.url()" class="mr-auto rounded-xl px-4 py-2.5 text-sm font-semibold text-slate-600 transition hover:bg-slate-100">Cancelar</Link>
                        <button type="button" class="btn-secondary !px-4 !py-2.5" :disabled="currentIndex === 0" @click="back">Atrás</button>
                        <button v-if="current !== 'review'" type="button" class="btn-primary !px-4 !py-2.5" :disabled="!canAdvance" @click="next">
                            {{ current === 'intro' ? 'Empezar' : 'Siguiente' }}
                        </button>
                        <button v-else type="button" class="btn-primary !px-4 !py-2.5" :disabled="form.processing" @click="submit">
                            {{ form.processing ? 'Creando…' : 'Crear entidad' }}
                        </button>
                    </div>
                </form>
            </div>

            <LogoPicker
                :open="pickerOpen"
                :label="form.name || 'la entidad'"
                :clients="clients"
                :selected-client-id="form.client_id"
                :own-name="form.name"
                :context-name="form.name"
                @choose="chooseClient"
                @upload="chooseUpload"
                @close="pickerOpen = false"
            />
        </div>
    </AdminLayout>
</template>
