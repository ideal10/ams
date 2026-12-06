<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import Layout from '@/admin/layouts/Default.vue';
import type { Entity } from '@/shared/types/models/Entity';
import type { EntityFormOptions } from '@/admin/types/EntityFormOptions';
import { index, store } from '@/actions/App/Http/Controllers/EntityController';

type TenantMode = 'none' | 'existing' | 'new';

type NewTenant = {
    domain: string;
    entity: string;
    department: string;
    identification_number: string;
    slogan: string;
    address: string;
    email: string;
    website: string;
    phone_number: string | null;
};

type StepKey = 'intro' | 'identity' | 'hierarchy' | 'tenant' | 'portals' | 'branding' | 'review';

const props = defineProps<EntityFormOptions & { domainSuffix: string }>();

const form = useForm<Entity & { modules: string[]; tenant_mode: TenantMode; new_tenant: NewTenant }>({
    tenant_mode: 'new',
    tenant_id: null,
    new_tenant: {
        domain: '',
        entity: 'Municipio',
        department: '',
        identification_number: '',
        slogan: '',
        address: '',
        email: '',
        website: '',
        phone_number: null,
    },
    parent_id: null,
    entity_level_id: null,
    name: '',
    slug: '',
    code: null,
    is_active: true,
    is_office_enabled: true,
    is_counter_enabled: true,
    branding: { logo: null, primary_color: null, secondary_color: null },
    modules: props.availableModules.map((module) => module.value),
});

const steps: { key: StepKey; title: string }[] = [
    { key: 'intro', title: 'Antes de empezar' },
    { key: 'identity', title: 'Identidad' },
    { key: 'hierarchy', title: 'Jerarquía' },
    { key: 'tenant', title: 'Tenant AMS' },
    { key: 'portals', title: 'Portales y módulos' },
    { key: 'branding', title: 'Marca' },
    { key: 'review', title: 'Revisión' },
];

/** Which step owns each validation error, so a rejected submit opens the right one. */
const errorSteps: [prefix: string, step: StepKey][] = [
    ['name', 'identity'],
    ['slug', 'identity'],
    ['code', 'identity'],
    ['is_active', 'identity'],
    ['parent_id', 'hierarchy'],
    ['entity_level_id', 'hierarchy'],
    ['tenant_mode', 'tenant'],
    ['tenant_id', 'tenant'],
    ['new_tenant', 'tenant'],
    ['is_office_enabled', 'portals'],
    ['is_counter_enabled', 'portals'],
    ['modules', 'portals'],
    ['branding', 'branding'],
];

const currentIndex = ref(0);
const furthestIndex = ref(0);
const current = computed(() => steps[currentIndex.value].key);

const slugTouched = ref(false);
const domainTouched = ref(false);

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

watch(() => form.slug, (slug) => {
    if (!domainTouched.value) {
        form.new_tenant.domain = slug;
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

const newTenantIsComplete = computed(() => {
    const tenant = form.new_tenant;

    return /^[a-z0-9_-]+$/.test(tenant.domain)
        && [tenant.entity, tenant.department, tenant.identification_number, tenant.slogan, tenant.address, tenant.email, tenant.website]
            .every((value) => value.trim() !== '');
});

const canAdvance = computed(() => {
    switch (current.value) {
        case 'identity':
            return form.name.trim() !== '' && slugIsValid.value;
        case 'tenant':
            return form.tenant_mode === 'none'
                || (form.tenant_mode === 'existing' && !!form.tenant_id)
                || (form.tenant_mode === 'new' && newTenantIsComplete.value);
        default:
            return true;
    }
});

function goTo(stepIndex: number) {
    if (stepIndex <= furthestIndex.value) {
        currentIndex.value = stepIndex;
    }
}

function next() {
    if (!canAdvance.value || currentIndex.value >= steps.length - 1) {
        return;
    }

    currentIndex.value++;
    furthestIndex.value = Math.max(furthestIndex.value, currentIndex.value);
}

function back() {
    if (currentIndex.value > 0) {
        currentIndex.value--;
    }
}

function stepHasErrors(step: StepKey): boolean {
    return Object.keys(form.errors).some((field) => errorSteps.some(([prefix, owner]) => owner === step && field.startsWith(prefix)));
}

function submit() {
    form.post(store.url(), {
        onError: () => {
            const firstWithErrors = steps.findIndex((step) => stepHasErrors(step.key));

            if (firstWithErrors !== -1) {
                currentIndex.value = firstWithErrors;
            }
        },
    });
}

const selectedParent = computed(() => props.parents.find((parent) => parent.id === form.parent_id)?.name ?? null);
const selectedLevel = computed(() => props.levels.find((level) => level.id === form.entity_level_id)?.name ?? null);
const selectedTenant = computed(() => props.tenants.find((tenant) => tenant.id === form.tenant_id)?.name ?? null);
const enabledModules = computed(() => props.availableModules.filter((module) => form.modules.includes(module.value)).map((module) => module.label));
const tenantHost = computed(() => `${form.new_tenant.domain || 'subdominio'}.${props.domainSuffix}`);

/** What AMS does when the wizard is confirmed, in order. */
const plannedActions = computed(() => {
    const actions: string[] = [];

    if (form.tenant_mode === 'new') {
        actions.push(`Crear el tenant «${form.name}» con el dominio ${tenantHost.value}.`);
        actions.push('Crear la base de datos del tenant y ejecutar sus migraciones. En producción este paso corre en la cola y puede tardar unos minutos.');
    }

    actions.push(`Crear la entidad «${form.name}» (${form.slug})${selectedParent.value ? ` dentro de ${selectedParent.value}` : ''}.`);

    if (form.tenant_mode === 'existing' && selectedTenant.value) {
        actions.push(`Ligarla al tenant existente «${selectedTenant.value}».`);
    }

    const portals = [form.is_office_enabled && 'Office', form.is_counter_enabled && 'Counter'].filter(Boolean);
    actions.push(portals.length ? `Habilitar ${portals.join(' y ')}.` : 'Dejar los dos portales apagados.');
    actions.push(enabledModules.value.length ? `Activar ${enabledModules.value.length} módulo(s) de Office.` : 'No activar ningún módulo de Office.');

    return actions;
});
</script>

<template>
    <Layout title="Crear entidad">
        <div class="row g-4">
            <nav class="col-12 col-lg-3">
                <ol class="list-group list-group-numbered">
                    <li
                        v-for="(step, stepIndex) in steps" :key="step.key"
                        class="list-group-item d-flex justify-content-between align-items-start"
                        :class="{ active: stepIndex === currentIndex, 'list-group-item-action': stepIndex <= furthestIndex, 'text-body-tertiary': stepIndex > furthestIndex }"
                        :role="stepIndex <= furthestIndex ? 'button' : undefined"
                        :aria-current="stepIndex === currentIndex ? 'step' : undefined"
                        @click="goTo(stepIndex)"
                    >
                        <span class="ms-2 me-auto">{{ step.title }}</span>
                        <span v-if="stepHasErrors(step.key)" class="badge text-bg-danger rounded-pill">!</span>
                    </li>
                </ol>
            </nav>

            <form class="col-12 col-lg-9" @submit.prevent>
                <!-- Antes de empezar -->
                <section v-if="current === 'intro'">
                    <h3 class="mb-3">Crear una entidad</h3>

                    <p>
                        Una <strong>entidad</strong> es una organización del directorio de Ideal10: una alcaldía, una
                        gobernación, una secretaría o un instituto descentralizado. Aparece en la página de inicio y puede
                        depender de otra entidad.
                    </p>

                    <p>
                        Un <strong>tenant</strong> es una instalación de AMS para esa entidad: su propia base de datos, su
                        subdominio, sus usuarios y sus datos de Tesorería. Una entidad puede existir solo en el directorio,
                        sin tenant, pero los portales necesitan uno:
                    </p>

                    <ul>
                        <li><strong>Office</strong>: el portal de los funcionarios, en <code>/office</code> del subdominio.</li>
                        <li><strong>Counter</strong>: el portal de los ciudadanos (facturas, paz y salvos), en la raíz del subdominio.</li>
                    </ul>

                    <h4 class="h5 mt-4">Pasos</h4>
                    <ol>
                        <li><strong>Identidad</strong>: nombre, slug (identificador en URLs) y código.</li>
                        <li><strong>Jerarquía</strong>: entidad padre y nivel, para ordenar el directorio.</li>
                        <li><strong>Tenant AMS</strong>: crear uno nuevo, ligar uno existente o no usar tenant.</li>
                        <li><strong>Portales y módulos</strong>: qué portales responden y qué módulos ve Office.</li>
                        <li><strong>Marca</strong>: logo y colores (opcional).</li>
                        <li><strong>Revisión</strong>: el resumen de lo que AMS va a hacer antes de confirmar.</li>
                    </ol>

                    <p class="form-text">
                        Nada se guarda hasta confirmar en el último paso. Todo se puede cambiar después: la entidad en
                        <strong>Entidades → Editar</strong> y el tenant en <strong>Tenants → Editar</strong>.
                    </p>
                </section>

                <!-- Identidad -->
                <section v-else-if="current === 'identity'">
                    <h3 class="mb-3">Identidad</h3>
                    <p class="text-body-secondary">
                        El nombre es el que ven los ciudadanos en el directorio. El slug se usa en URLs y debe ser único;
                        se propone a partir del nombre.
                    </p>

                    <div class="mb-3">
                        <label for="name" class="form-label">Nombre</label>
                        <input type="text" id="name" class="form-control" :class="{ 'is-invalid': form.errors.name }" placeholder="Alcaldía de Cubarral" required v-model="form.name">
                        <p class="invalid-feedback">{{ form.errors.name }}</p>
                    </div>

                    <div class="mb-3 row">
                        <div class="col">
                            <label for="slug" class="form-label">Slug</label>
                            <input type="text" id="slug" class="form-control" :class="{ 'is-invalid': form.errors.slug || (form.slug && !slugIsValid) }" required v-model="form.slug" @input="slugTouched = true">
                            <p class="invalid-feedback">{{ form.errors.slug ?? 'Solo minúsculas, números, guiones y guiones bajos.' }}</p>
                        </div>

                        <div class="col">
                            <label for="code" class="form-label">Código <span class="text-body-secondary">(opcional)</span></label>
                            <input type="text" id="code" class="form-control" :class="{ 'is-invalid': form.errors.code }" placeholder="DANE, NIT u otro código interno" v-model="form.code">
                            <p class="invalid-feedback">{{ form.errors.code }}</p>
                        </div>
                    </div>

                    <div class="form-check form-switch mb-1">
                        <input class="form-check-input" type="checkbox" role="switch" id="is_active" v-model="form.is_active">
                        <label class="form-check-label" for="is_active">Activa</label>
                    </div>
                    <p class="form-text">Una entidad inactiva no aparece en el directorio.</p>
                </section>

                <!-- Jerarquía -->
                <section v-else-if="current === 'hierarchy'">
                    <h3 class="mb-3">Jerarquía</h3>
                    <p class="text-body-secondary">
                        La entidad padre agrupa dependencias (por ejemplo, una secretaría dentro de su gobernación). El
                        nivel clasifica la entidad; los niveles se administran en <strong>Niveles de entidad</strong>.
                        Ambos son opcionales.
                    </p>

                    <div class="mb-3 row">
                        <div class="col">
                            <label for="parent_id" class="form-label">Entidad padre</label>
                            <select id="parent_id" class="form-select" :class="{ 'is-invalid': form.errors.parent_id }" v-model="form.parent_id">
                                <option :value="null">Ninguna</option>
                                <option v-for="parent in parents" :key="parent.id" :value="parent.id">{{ parent.name }}</option>
                            </select>
                            <p class="invalid-feedback">{{ form.errors.parent_id }}</p>
                        </div>

                        <div class="col">
                            <label for="entity_level_id" class="form-label">Nivel</label>
                            <select id="entity_level_id" class="form-select" :class="{ 'is-invalid': form.errors.entity_level_id }" v-model="form.entity_level_id">
                                <option :value="null">Sin nivel</option>
                                <option v-for="level in levels" :key="level.id" :value="level.id">{{ level.name }}</option>
                            </select>
                            <p class="invalid-feedback">{{ form.errors.entity_level_id }}</p>
                        </div>
                    </div>
                </section>

                <!-- Tenant AMS -->
                <section v-else-if="current === 'tenant'">
                    <h3 class="mb-3">Tenant AMS</h3>
                    <p class="text-body-secondary">
                        Elija cómo usará AMS esta entidad. Un tenant solo puede pertenecer a una entidad.
                    </p>

                    <div class="list-group mb-4">
                        <label class="list-group-item d-flex gap-3">
                            <input class="form-check-input flex-shrink-0" type="radio" value="new" v-model="form.tenant_mode">
                            <span>
                                <strong>Crear un tenant nuevo</strong>
                                <small class="d-block text-body-secondary">
                                    AMS crea la base de datos, la migra y responde en un subdominio propio. Úselo para una
                                    entidad que empieza a usar AMS.
                                </small>
                            </span>
                        </label>
                        <label class="list-group-item d-flex gap-3" :class="{ disabled: !tenants.length }">
                            <input class="form-check-input flex-shrink-0" type="radio" value="existing" :disabled="!tenants.length" v-model="form.tenant_mode">
                            <span>
                                <strong>Ligar un tenant existente</strong>
                                <small class="d-block text-body-secondary">
                                    Para un tenant que ya existe y aún no tiene entidad.
                                    <template v-if="!tenants.length">No hay tenants libres.</template>
                                </small>
                            </span>
                        </label>
                        <label class="list-group-item d-flex gap-3">
                            <input class="form-check-input flex-shrink-0" type="radio" value="none" v-model="form.tenant_mode">
                            <span>
                                <strong>Sin tenant</strong>
                                <small class="d-block text-body-secondary">
                                    La entidad solo aparece en el directorio; sus portales quedan apagados. Puede ligarle un
                                    tenant más adelante.
                                </small>
                            </span>
                        </label>
                    </div>
                    <p v-if="form.errors.tenant_mode" class="text-danger small">{{ form.errors.tenant_mode }}</p>

                    <div v-if="form.tenant_mode === 'existing'" class="mb-3">
                        <label for="tenant_id" class="form-label">Tenant</label>
                        <select id="tenant_id" class="form-select" :class="{ 'is-invalid': form.errors.tenant_id }" v-model="form.tenant_id">
                            <option :value="null" disabled>Seleccione un tenant</option>
                            <option v-for="tenant in tenants" :key="tenant.id" :value="tenant.id">{{ tenant.name }}</option>
                        </select>
                        <p class="invalid-feedback">{{ form.errors.tenant_id }}</p>
                    </div>

                    <div v-else-if="form.tenant_mode === 'new'">
                        <div class="mb-3">
                            <label for="new_tenant_domain" class="form-label">Subdominio</label>
                            <div class="input-group has-validation">
                                <input type="text" id="new_tenant_domain" class="form-control" :class="{ 'is-invalid': form.errors['new_tenant.domain'] }" required v-model="form.new_tenant.domain" @input="domainTouched = true">
                                <span class="input-group-text">.{{ domainSuffix }}</span>
                                <p class="invalid-feedback">{{ form.errors['new_tenant.domain'] }}</p>
                            </div>
                            <p class="form-text">
                                Counter responderá en <code>{{ tenantHost }}</code> y Office en
                                <code>{{ tenantHost }}/office</code>.
                            </p>
                        </div>

                        <p class="text-body-secondary">
                            Estos datos aparecen en los documentos que AMS genera (facturas, paz y salvos). El tenant toma
                            el nombre de la entidad.
                        </p>

                        <div class="mb-3 row">
                            <div class="col">
                                <label for="new_tenant_entity" class="form-label">Tipo de entidad</label>
                                <input type="text" id="new_tenant_entity" class="form-control" :class="{ 'is-invalid': form.errors['new_tenant.entity'] }" placeholder="Municipio" required v-model="form.new_tenant.entity">
                                <p class="invalid-feedback">{{ form.errors['new_tenant.entity'] }}</p>
                            </div>
                            <div class="col">
                                <label for="new_tenant_department" class="form-label">Departamento</label>
                                <input type="text" id="new_tenant_department" class="form-control" :class="{ 'is-invalid': form.errors['new_tenant.department'] }" placeholder="Meta" required v-model="form.new_tenant.department">
                                <p class="invalid-feedback">{{ form.errors['new_tenant.department'] }}</p>
                            </div>
                            <div class="col">
                                <label for="new_tenant_identification_number" class="form-label">NIT</label>
                                <input type="text" id="new_tenant_identification_number" class="form-control" :class="{ 'is-invalid': form.errors['new_tenant.identification_number'] }" placeholder="800000000-1" required v-model="form.new_tenant.identification_number">
                                <p class="invalid-feedback">{{ form.errors['new_tenant.identification_number'] }}</p>
                            </div>
                        </div>

                        <div class="mb-3 row">
                            <div class="col">
                                <label for="new_tenant_slogan" class="form-label">Lema</label>
                                <input type="text" id="new_tenant_slogan" class="form-control" :class="{ 'is-invalid': form.errors['new_tenant.slogan'] }" required v-model="form.new_tenant.slogan">
                                <p class="invalid-feedback">{{ form.errors['new_tenant.slogan'] }}</p>
                            </div>
                            <div class="col">
                                <label for="new_tenant_address" class="form-label">Dirección</label>
                                <input type="text" id="new_tenant_address" class="form-control" :class="{ 'is-invalid': form.errors['new_tenant.address'] }" required v-model="form.new_tenant.address">
                                <p class="invalid-feedback">{{ form.errors['new_tenant.address'] }}</p>
                            </div>
                        </div>

                        <div class="mb-3 row">
                            <div class="col">
                                <label for="new_tenant_email" class="form-label">Correo</label>
                                <input type="email" id="new_tenant_email" class="form-control" :class="{ 'is-invalid': form.errors['new_tenant.email'] }" required v-model="form.new_tenant.email">
                                <p class="invalid-feedback">{{ form.errors['new_tenant.email'] }}</p>
                            </div>
                            <div class="col">
                                <label for="new_tenant_website" class="form-label">Sitio web</label>
                                <input type="url" id="new_tenant_website" class="form-control" :class="{ 'is-invalid': form.errors['new_tenant.website'] }" placeholder="https://" required v-model="form.new_tenant.website">
                                <p class="invalid-feedback">{{ form.errors['new_tenant.website'] }}</p>
                            </div>
                            <div class="col">
                                <label for="new_tenant_phone_number" class="form-label">Teléfono <span class="text-body-secondary">(opcional)</span></label>
                                <input type="text" id="new_tenant_phone_number" class="form-control" :class="{ 'is-invalid': form.errors['new_tenant.phone_number'] }" v-model="form.new_tenant.phone_number">
                                <p class="invalid-feedback">{{ form.errors['new_tenant.phone_number'] }}</p>
                            </div>
                        </div>

                        <p class="form-text">
                            El logo y la firma de los documentos se suben después, en <strong>Tenants → Editar</strong>.
                        </p>
                    </div>
                </section>

                <!-- Portales y módulos -->
                <section v-else-if="current === 'portals'">
                    <h3 class="mb-3">Portales y módulos</h3>
                    <p class="text-body-secondary">
                        Un portal apagado responde 404 en el subdominio; las APIs (webhooks de pago, Financiero) siguen
                        funcionando. Los módulos controlan qué secciones aparecen en la navegación de Office.
                    </p>

                    <div v-if="!hasTenant" class="alert alert-secondary">
                        Esta entidad no tendrá tenant, así que sus portales quedan apagados.
                    </div>

                    <div class="form-check form-switch mb-1">
                        <input class="form-check-input" :class="{ 'is-invalid': form.errors.is_office_enabled }" type="checkbox" role="switch" id="is_office_enabled" :disabled="!hasTenant" v-model="form.is_office_enabled">
                        <label class="form-check-label" for="is_office_enabled">Office (funcionarios)</label>
                        <p class="invalid-feedback">{{ form.errors.is_office_enabled }}</p>
                    </div>
                    <div class="form-check form-switch mb-4">
                        <input class="form-check-input" :class="{ 'is-invalid': form.errors.is_counter_enabled }" type="checkbox" role="switch" id="is_counter_enabled" :disabled="!hasTenant" v-model="form.is_counter_enabled">
                        <label class="form-check-label" for="is_counter_enabled">Counter (ciudadanos)</label>
                        <p class="invalid-feedback">{{ form.errors.is_counter_enabled }}</p>
                    </div>

                    <h4 class="h5">Módulos de Office</h4>
                    <div v-for="module in availableModules" :key="module.value" class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" role="switch" :id="`module_${module.value}`" :value="module.value" v-model="form.modules">
                        <label class="form-check-label" :for="`module_${module.value}`">{{ module.label }}</label>
                    </div>
                    <p class="text-danger small">{{ form.errors.modules }}</p>
                </section>

                <!-- Marca -->
                <section v-else-if="current === 'branding' && form.branding">
                    <h3 class="mb-3">Marca</h3>
                    <p class="text-body-secondary">
                        El logo aparece en el directorio. Los colores son hexadecimales (<code>#1a2b3c</code>). Puede dejar
                        este paso vacío.
                    </p>

                    <div class="mb-3">
                        <label for="branding_logo" class="form-label">URL del logo</label>
                        <input type="text" id="branding_logo" class="form-control" :class="{ 'is-invalid': form.errors['branding.logo'] }" v-model="form.branding.logo">
                        <p class="invalid-feedback">{{ form.errors['branding.logo'] }}</p>
                    </div>

                    <div class="mb-3 row">
                        <div class="col">
                            <label for="branding_primary_color" class="form-label">Color primario</label>
                            <input type="text" id="branding_primary_color" class="form-control" placeholder="#1a2b3c" :class="{ 'is-invalid': form.errors['branding.primary_color'] }" v-model="form.branding.primary_color">
                            <p class="invalid-feedback">{{ form.errors['branding.primary_color'] }}</p>
                        </div>
                        <div class="col">
                            <label for="branding_secondary_color" class="form-label">Color secundario</label>
                            <input type="text" id="branding_secondary_color" class="form-control" placeholder="#1a2b3c" :class="{ 'is-invalid': form.errors['branding.secondary_color'] }" v-model="form.branding.secondary_color">
                            <p class="invalid-feedback">{{ form.errors['branding.secondary_color'] }}</p>
                        </div>
                    </div>
                </section>

                <!-- Revisión -->
                <section v-else-if="current === 'review'">
                    <h3 class="mb-3">Revisión</h3>

                    <dl class="row">
                        <dt class="col-sm-3">Nombre</dt>
                        <dd class="col-sm-9">{{ form.name }} <code>{{ form.slug }}</code><span v-if="form.code"> · {{ form.code }}</span></dd>

                        <dt class="col-sm-3">Estado</dt>
                        <dd class="col-sm-9">{{ form.is_active ? 'Activa' : 'Inactiva' }}</dd>

                        <dt class="col-sm-3">Jerarquía</dt>
                        <dd class="col-sm-9">{{ selectedParent ?? 'Sin entidad padre' }} · {{ selectedLevel ?? 'Sin nivel' }}</dd>

                        <dt class="col-sm-3">Tenant</dt>
                        <dd class="col-sm-9">
                            <template v-if="form.tenant_mode === 'new'">Nuevo, en <code>{{ tenantHost }}</code></template>
                            <template v-else-if="form.tenant_mode === 'existing'">{{ selectedTenant }}</template>
                            <template v-else>Sin tenant</template>
                        </dd>

                        <dt class="col-sm-3">Módulos</dt>
                        <dd class="col-sm-9">{{ enabledModules.join(', ') || 'Ninguno' }}</dd>
                    </dl>

                    <h4 class="h5 mt-4">Al confirmar, AMS va a:</h4>
                    <ol>
                        <li v-for="action in plannedActions" :key="action">{{ action }}</li>
                    </ol>

                    <h4 class="h5 mt-4">Después</h4>
                    <ul>
                        <li v-if="form.tenant_mode === 'new'">Subir el logo y la firma del tenant en <strong>Tenants → Editar</strong>.</li>
                        <li v-if="hasTenant">Crear los usuarios de Office de la entidad.</li>
                        <li v-if="hasTenant">Si la entidad trabajaba en Financiero, migrar sus datos con los comandos <code>dfu:</code>.</li>
                        <li>Revisar la entidad en el directorio de la página de inicio.</li>
                    </ul>

                    <div v-if="form.hasErrors" class="alert alert-danger">
                        Revise los pasos marcados con <span class="badge text-bg-danger rounded-pill">!</span>.
                    </div>
                </section>

                <div class="d-flex gap-2 mt-4 pt-3 border-top">
                    <Link :href="index()" class="btn btn-outline-secondary me-auto">Cancelar</Link>
                    <button type="button" class="btn btn-outline-primary" :disabled="currentIndex === 0" @click="back">Atrás</button>
                    <button v-if="current !== 'review'" type="button" class="btn btn-primary" :disabled="!canAdvance" @click="next">
                        {{ current === 'intro' ? 'Empezar' : 'Siguiente' }}
                    </button>
                    <button v-else type="button" class="btn btn-success" :disabled="form.processing" @click="submit">
                        {{ form.processing ? 'Creando…' : 'Crear entidad' }}
                    </button>
                </div>
            </form>
        </div>
    </Layout>
</template>
