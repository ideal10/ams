<script setup lang="ts">
/**
 * Integraciones → Puente con Financiero: per tenant, whether AMS can call
 * Financiero (the API token AMS presents) and Financiero can call AMS (its
 * service token), with a live connectivity check. Secrets are write-only:
 * the page only knows whether they are set.
 */
import { useHttp } from '@inertiajs/vue3';
import { reactive } from 'vue';
import { checkConnectivity, mintToken, updateApiToken } from '@/actions/App/Http/Controllers/FinancieroBridgeController';
import AdminIcon from '@/admin/components/AdminIcon.vue';
import PageHeader from '@/admin/components/PageHeader.vue';
import AdminLayout from '@/admin/layouts/AdminLayout.vue';
import { useTrans } from '@/admin/lib/i18n';

interface BridgeTenant {
    id: string;
    name: string;
    domain: string | null;
    has_api_token: boolean;
    service_token: { abilities: string[]; created_at: string; last_used_at: string | null } | null;
}

interface CheckState {
    status: 'checking' | 'ok' | 'failed';
    detail?: string;
}

interface MintState {
    open: boolean;
    scheme: string;
    host: string;
    port: number;
    command?: string;
    error?: string;
}

interface CheckResponse {
    ok: boolean;
    latency_ms?: number;
    message?: string;
}

interface MintResponse {
    token: string;
    ams_configure_command: string;
}

const props = defineProps<{ tenants: BridgeTenant[]; defaultHost: string | null }>();

const __ = useTrans();
const checkHttp = useHttp<Record<string, never>, CheckResponse>({});
const mintHttp = useHttp<{ scheme: string; host: string; port: number }, MintResponse>({ scheme: 'https', host: '', port: 443 });
const tokenHttp = useHttp<{ token: string }, { has_api_token: boolean }>({ token: '' });

const tokens = reactive<Record<string, { open: boolean; value: string; error?: string }>>(
    Object.fromEntries(props.tenants.map((tenant) => [tenant.id, { open: false, value: '' }])),
);
const configured = reactive<Record<string, boolean>>(Object.fromEntries(props.tenants.map((tenant) => [tenant.id, tenant.has_api_token])));
const checks = reactive<Record<string, CheckState>>({});
const mints = reactive<Record<string, MintState>>(
    Object.fromEntries(props.tenants.map((tenant) => [tenant.id, { open: false, scheme: 'https', host: props.defaultHost ?? '', port: 443 }])),
);

const dateFormat = new Intl.DateTimeFormat('es-CO', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'America/Bogota' });

function runCheck(tenant: BridgeTenant): void {
    checks[tenant.id] = { status: 'checking' };
    checkHttp.post(checkConnectivity.url(tenant.id), {
        onSuccess: (response) => {
            checks[tenant.id] = response.ok
                ? { status: 'ok', detail: `${response.latency_ms} ms` }
                : { status: 'failed', detail: response.message };
        },
        onError: () => {
            checks[tenant.id] = { status: 'failed', detail: __('La solicitud falló.') };
        },
    });
}

function mint(tenant: BridgeTenant): void {
    const state = mints[tenant.id]!;
    state.error = undefined;
    mintHttp.scheme = state.scheme;
    mintHttp.host = state.host;
    mintHttp.port = state.port;
    mintHttp.post(mintToken.url(tenant.id), {
        onSuccess: (response) => {
            state.command = response.ams_configure_command;
        },
        onError: () => {
            state.error = __('Revisa el esquema, el host y el puerto.');
        },
    });
}

function saveApiToken(tenant: BridgeTenant): void {
    const state = tokens[tenant.id]!;
    state.error = undefined;
    tokenHttp.token = state.value;
    tokenHttp.put(updateApiToken.url(tenant.id), {
        onSuccess: () => {
            configured[tenant.id] = true;
            Object.assign(state, { open: false, value: '' });
        },
        onError: (errors) => {
            state.error = errors.token ?? __('No se pudo guardar el token.');
        },
    });
}

function dismiss(tenant: BridgeTenant): void {
    Object.assign(mints[tenant.id]!, { open: false, command: undefined, error: undefined });
}
</script>

<template>
    <AdminLayout>
        <template #header>
            <PageHeader :title="__('Puente Financiero')" />
        </template>

        <p class="mb-4 max-w-3xl text-sm text-slate-500">{{ __('AMS llama a Financiero con el token de API de cada tenant; Financiero llama a AMS con su token de servicio. Los tokens nunca se vuelven a mostrar.') }}</p>

        <div class="space-y-4">
            <section v-for="tenant in tenants" :key="tenant.id" class="card" :data-tenant="tenant.id">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div class="min-w-0">
                        <h2 class="font-bold text-slate-900">{{ tenant.name }}</h2>
                        <p class="text-sm text-slate-500">{{ tenant.domain ?? '—' }}</p>
                    </div>
                    <div v-if="can('financiero-bridge.update')" class="flex flex-wrap gap-2">
                        <button type="button" class="btn-secondary !px-3 !py-1.5 text-xs" :disabled="checks[tenant.id]?.status === 'checking'" @click="runCheck(tenant)">
                            <AdminIcon name="arrows-right-left" class="h-4 w-4" />
                            {{ __('Probar conexión') }}
                        </button>
                        <button type="button" class="btn-secondary !px-3 !py-1.5 text-xs" @click="mints[tenant.id]!.open = true">
                            <AdminIcon name="key" class="h-4 w-4" />
                            {{ __('Generar token de servicio') }}
                        </button>
                    </div>
                </div>

                <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-3">
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('Token de API') }}</dt>
                        <dd class="mt-1 flex items-center gap-2">
                            <span :class="['rounded-full px-2 py-0.5 text-xs font-semibold', configured[tenant.id] ? 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200' : 'bg-red-50 text-red-700 ring-1 ring-red-200']">
                                {{ configured[tenant.id] ? __('Configurado') : __('Falta') }}
                            </span>
                            <button v-if="can('financiero-bridge.update')" type="button" class="text-xs font-semibold text-emerald-700 hover:underline" @click="tokens[tenant.id]!.open = true">
                                {{ configured[tenant.id] ? __('Reemplazar') : __('Configurar') }}
                            </button>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('Token de servicio') }}</dt>
                        <dd class="mt-1">
                            <template v-if="tenant.service_token">
                                <span class="text-slate-900">{{ tenant.service_token.abilities.join(', ') }}</span>
                                <p class="text-xs text-slate-500">
                                    {{ __('Último uso') }}: {{ tenant.service_token.last_used_at ? dateFormat.format(new Date(tenant.service_token.last_used_at)) : __('nunca') }}
                                </p>
                            </template>
                            <span v-else class="text-slate-500">{{ __('Ninguno') }}</span>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('Conexión') }}</dt>
                        <dd class="mt-1">
                            <span v-if="!checks[tenant.id]" class="text-slate-500">{{ __('Sin probar') }}</span>
                            <span v-else-if="checks[tenant.id]!.status === 'checking'" class="text-slate-500">{{ __('Probando…') }}</span>
                            <span v-else-if="checks[tenant.id]!.status === 'ok'" class="font-semibold text-emerald-700">{{ __('Conectado') }} ({{ checks[tenant.id]!.detail }})</span>
                            <span v-else class="text-red-700">{{ __('Falló') }}: {{ checks[tenant.id]!.detail }}</span>
                        </dd>
                    </div>
                </dl>

                <form v-if="tokens[tenant.id]!.open" class="mt-4 border-t border-slate-100 pt-4" @submit.prevent="saveApiToken(tenant)">
                    <label :for="`token-${tenant.id}`" class="field-label">{{ __('Token que AMS presenta a Financiero (AMS_INBOUND_TOKEN de Financiero). No se vuelve a mostrar.') }}</label>
                    <div class="flex flex-wrap gap-2">
                        <input :id="`token-${tenant.id}`" v-model="tokens[tenant.id]!.value" type="password" autocomplete="off" minlength="16" class="field-input min-w-0 flex-1" required>
                        <button type="submit" class="btn-primary !px-4 !py-2" :disabled="tokenHttp.processing">{{ __('Guardar') }}</button>
                        <button type="button" class="btn-secondary !px-4 !py-2" @click="tokens[tenant.id]!.open = false">{{ __('Cancelar') }}</button>
                    </div>
                    <p v-if="tokens[tenant.id]!.error" class="mt-2 text-sm text-red-600">{{ tokens[tenant.id]!.error }}</p>
                </form>

                <div v-if="mints[tenant.id]!.open" class="mt-4 border-t border-slate-100 pt-4">
                    <div v-if="mints[tenant.id]!.command">
                        <p class="mb-2 text-sm text-slate-700">{{ __('Ejecuta esto en Financiero antes de 24 horas; hasta entonces sirve el token anterior. El token se muestra solo esta vez:') }}</p>
                        <pre class="mb-3 overflow-x-auto rounded-lg bg-slate-900 p-3 text-xs text-slate-100"><code>{{ mints[tenant.id]!.command }}</code></pre>
                        <button type="button" class="btn-secondary !px-4 !py-2" @click="dismiss(tenant)">{{ __('Cerrar') }}</button>
                    </div>
                    <form v-else class="grid items-end gap-3 sm:grid-cols-[8rem_minmax(0,1fr)_7rem_auto]" @submit.prevent="mint(tenant)">
                        <div>
                            <label :for="`scheme-${tenant.id}`" class="field-label">{{ __('Esquema') }}</label>
                            <select :id="`scheme-${tenant.id}`" v-model="mints[tenant.id]!.scheme" class="field-input">
                                <option value="https">https</option>
                                <option value="http">http</option>
                            </select>
                        </div>
                        <div>
                            <label :for="`host-${tenant.id}`" class="field-label">{{ __('Host') }}</label>
                            <input :id="`host-${tenant.id}`" v-model="mints[tenant.id]!.host" class="field-input" required>
                        </div>
                        <div>
                            <label :for="`port-${tenant.id}`" class="field-label">{{ __('Puerto') }}</label>
                            <input :id="`port-${tenant.id}`" v-model.number="mints[tenant.id]!.port" type="number" min="1" max="65535" class="field-input" required>
                        </div>
                        <div class="flex gap-2">
                            <button type="submit" class="btn-primary !px-4 !py-2.5" :disabled="mintHttp.processing">{{ __('Generar') }}</button>
                            <button type="button" class="btn-secondary !px-4 !py-2.5" @click="dismiss(tenant)">{{ __('Cancelar') }}</button>
                        </div>
                        <p v-if="mints[tenant.id]!.error" class="text-sm text-red-600 sm:col-span-4">{{ mints[tenant.id]!.error }}</p>
                    </form>
                </div>
            </section>

            <p v-if="!tenants.length" class="card text-center text-sm text-slate-500">{{ __('Todavía no hay tenants.') }}</p>
        </div>
    </AdminLayout>
</template>
