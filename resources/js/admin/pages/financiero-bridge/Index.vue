<script setup lang="ts">
import { reactive } from 'vue';
import { useHttp } from '@inertiajs/vue3';
import Layout from '@/admin/layouts/AdminLayout.vue';
import Table from '@/shared/components/Table.vue';
import { checkConnectivity, mintToken, updateApiToken } from '@/actions/App/Http/Controllers/FinancieroBridgeController';

interface BridgeTenant {
    id: string;
    name: string;
    domain: string | null;
    has_api_token: boolean;
    service_token: { abilities: string[]; created_at: string; last_used_at: string | null } | null;
}

interface CheckState {
    status: 'idle' | 'checking' | 'ok' | 'failed';
    detail?: string;
}

interface MintState {
    open: boolean;
    scheme: string;
    host: string;
    port: number;
    token?: string;
    command?: string;
    error?: string;
}

const props = defineProps<{ tenants: BridgeTenant[]; defaultHost: string }>();

const checkHttp = useHttp({});
const mintHttp = useHttp<{ scheme: string; host: string; port: number }>({ scheme: 'https', host: '', port: 443 });

const tokenHttp = useHttp<{ token: string }>({ token: '' });
const tokens = reactive<Record<string, { open: boolean; value: string; error?: string; saved?: boolean }>>(
    Object.fromEntries(props.tenants.map((t) => [t.id, { open: false, value: '' }])),
);
const configured = reactive<Record<string, boolean>>(Object.fromEntries(props.tenants.map((t) => [t.id, t.has_api_token])));

const checks = reactive<Record<string, CheckState>>({});
const mints = reactive<Record<string, MintState>>(
    Object.fromEntries(props.tenants.map((t) => [t.id, { open: false, scheme: 'https', host: props.defaultHost ?? '', port: 443 }])),
);

function runCheck(tenant: BridgeTenant) {
    checks[tenant.id] = { status: 'checking' };
    checkHttp.post(checkConnectivity(tenant.id).url, {
        onSuccess: (response: { ok: boolean; latency_ms?: number; message?: string }) => {
            checks[tenant.id] = response.ok
                ? { status: 'ok', detail: `${response.latency_ms} ms` }
                : { status: 'failed', detail: response.message };
        },
        onError: () => {
            checks[tenant.id] = { status: 'failed', detail: 'Request failed' };
        },
    });
}

function mint(tenant: BridgeTenant) {
    const state = mints[tenant.id];
    state.error = undefined;
    mintHttp.scheme = state.scheme;
    mintHttp.host = state.host;
    mintHttp.port = state.port;
    mintHttp.post(mintToken(tenant.id).url, {
        onSuccess: (response: { token: string; ams_configure_command: string }) => {
            state.token = response.token;
            state.command = response.ams_configure_command;
        },
        onError: () => {
            state.error = 'Check scheme, host and port.';
        },
    });
}

function saveApiToken(tenant: BridgeTenant) {
    const state = tokens[tenant.id];
    state.error = undefined;
    tokenHttp.token = state.value;
    tokenHttp.put(updateApiToken(tenant.id).url, {
        onSuccess: () => {
            configured[tenant.id] = true;
            Object.assign(state, { open: false, value: '', saved: true });
        },
        onError: (errors: Record<string, string>) => {
            state.error = errors.token ?? 'Could not save the token.';
        },
    });
}

function dismiss(tenant: BridgeTenant) {
    Object.assign(mints[tenant.id], { open: false, token: undefined, command: undefined, error: undefined });
}
</script>

<template>
    <Layout title="Financiero Bridge">
        <Table :headers="['Tenant', 'Domain', 'API token', 'Service token', 'Connectivity', 'Actions']">
            <template #rows>
                <template v-for="tenant in tenants" :key="tenant.id">
                    <tr>
                        <td class="text-center">{{ tenant.name }}</td>
                        <td class="text-center">{{ tenant.domain ?? '—' }}</td>
                        <td class="text-center">
                            <span :class="configured[tenant.id] ? 'text-success' : 'text-danger'">{{ configured[tenant.id] ? 'Configured' : 'Missing' }}</span>
                            <div><button class="btn btn-sm btn-link p-0" @click="tokens[tenant.id].open = true">{{ configured[tenant.id] ? 'Replace' : 'Set' }}</button></div>
                        </td>
                        <td class="text-center">
                            <template v-if="tenant.service_token">
                                <div>{{ tenant.service_token.abilities.join(', ') }}</div>
                                <small class="text-muted">
                                    Last used: {{ tenant.service_token.last_used_at ? $print.dates.timestamp(tenant.service_token.last_used_at) : 'never' }}
                                </small>
                            </template>
                            <span v-else class="text-muted">None</span>
                        </td>
                        <td class="text-center">
                            <span v-if="!checks[tenant.id] || checks[tenant.id].status === 'idle'" class="text-muted">Not checked</span>
                            <span v-else-if="checks[tenant.id].status === 'checking'">Checking…</span>
                            <span v-else-if="checks[tenant.id].status === 'ok'" class="text-success">OK ({{ checks[tenant.id].detail }})</span>
                            <span v-else class="text-danger">Failed: {{ checks[tenant.id].detail }}</span>
                        </td>
                        <td class="text-center">
                            <button class="btn btn-sm btn-outline-primary me-1" :disabled="checks[tenant.id]?.status === 'checking'" @click="runCheck(tenant)">
                                Check connectivity
                            </button>
                            <button class="btn btn-sm btn-outline-secondary" @click="mints[tenant.id].open = true">Generate new token</button>
                        </td>
                    </tr>
                    <tr v-if="tokens[tenant.id].open">
                        <td colspan="6">
                            <form class="row g-2 align-items-end" @submit.prevent="saveApiToken(tenant)">
                                <div class="col">
                                    <label class="form-label mb-0">Token AMS presents to financiero (financiero's AMS_INBOUND_TOKEN). Write-only: it is never shown again.</label>
                                    <input v-model="tokens[tenant.id].value" type="password" autocomplete="off" minlength="16" class="form-control form-control-sm" required>
                                </div>
                                <div class="col-auto">
                                    <button class="btn btn-sm btn-primary me-1" type="submit" :disabled="tokenHttp.processing">Save</button>
                                    <button class="btn btn-sm btn-outline-secondary" type="button" @click="tokens[tenant.id].open = false">Cancel</button>
                                </div>
                                <div v-if="tokens[tenant.id].error" class="text-danger">{{ tokens[tenant.id].error }}</div>
                            </form>
                        </td>
                    </tr>
                    <tr v-if="mints[tenant.id].open">
                        <td colspan="6">
                            <div v-if="mints[tenant.id].token">
                                <p class="mb-1">Run this in financiero within 24 hours; the previous token works until then. The token is shown only once:</p>
                                <pre class="mb-2"><code>{{ mints[tenant.id].command }}</code></pre>
                                <button class="btn btn-sm btn-outline-secondary" @click="dismiss(tenant)">Dismiss</button>
                            </div>
                            <form v-else class="row g-2 align-items-end" @submit.prevent="mint(tenant)">
                                <div class="col-auto">
                                    <label class="form-label mb-0">Scheme</label>
                                    <select v-model="mints[tenant.id].scheme" class="form-select form-select-sm">
                                        <option value="https">https</option>
                                        <option value="http">http</option>
                                    </select>
                                </div>
                                <div class="col">
                                    <label class="form-label mb-0">Host</label>
                                    <input v-model="mints[tenant.id].host" class="form-control form-control-sm" required>
                                </div>
                                <div class="col-auto">
                                    <label class="form-label mb-0">Port</label>
                                    <input v-model.number="mints[tenant.id].port" type="number" min="1" max="65535" class="form-control form-control-sm" required>
                                </div>
                                <div class="col-auto">
                                    <button class="btn btn-sm btn-primary me-1" type="submit" :disabled="mintHttp.processing">Generate</button>
                                    <button class="btn btn-sm btn-outline-secondary" type="button" @click="dismiss(tenant)">Cancel</button>
                                </div>
                                <div v-if="mints[tenant.id].error" class="text-danger">{{ mints[tenant.id].error }}</div>
                            </form>
                        </td>
                    </tr>
                </template>
            </template>
        </Table>
    </Layout>
</template>
