<script setup lang="ts">
import { computed } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import Layout from '@/admin/layouts/Default.vue';
import Table from '@/shared/components/Table.vue';
import PaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { AdminCommandKind, AdminCommandRun } from '@/admin/types/models/AdminCommandRun';
import { show, store } from '@/actions/App/Http/Controllers/AdminCommandRunController';

const { runs, commands, tenants, rerun } = defineProps<{
    runs: LengthAwarePaginator<AdminCommandRun>,
    commands: { name: string; description: string }[],
    tenants: { id: string; name: string }[],
    rerun: { kind: AdminCommandKind; command: string | null; arguments: string | null; code: string | null; tenant_id: string | null } | null,
}>();

const form = useForm({
    kind: (rerun?.kind ?? 'artisan') as AdminCommandKind,
    command: rerun?.command ?? '',
    arguments: rerun?.arguments ?? '',
    code: rerun?.code ?? '',
    tenant_id: rerun?.tenant_id ?? '',
    password: '',
});

const description = computed(() => commands.find((command) => command.name === form.command)?.description ?? '');

function submit() {
    form.transform((data) => ({ ...data, tenant_id: data.tenant_id || null }))
        .post(store.url(), { onFinish: () => form.reset('password') });
}

const statusClass: Record<string, string> = {
    queued: 'text-bg-secondary',
    running: 'text-bg-info',
    succeeded: 'text-bg-success',
    failed: 'text-bg-danger',
};
</script>

<template>
    <Layout title="Command Runner">
        <form class="mb-5" @submit.prevent="submit">
            <p class="form-text">
                Runs on the server as the application user, through the queue. Every run is kept below with its output.
            </p>

            <div class="mb-3">
                <div class="form-check form-check-inline">
                    <input class="form-check-input" type="radio" id="kind-artisan" value="artisan" v-model="form.kind">
                    <label class="form-check-label" for="kind-artisan">Artisan command</label>
                </div>
                <div class="form-check form-check-inline">
                    <input class="form-check-input" type="radio" id="kind-php" value="php" v-model="form.kind">
                    <label class="form-check-label" for="kind-php">PHP script</label>
                </div>
            </div>

            <template v-if="form.kind === 'artisan'">
                <div class="mb-3 row">
                    <div class="col-md-4">
                        <label for="command" class="form-label">Command</label>
                        <input id="command" list="artisan-commands" class="form-control font-monospace" :class="{ 'is-invalid': form.errors.command }" v-model="form.command" autocomplete="off" placeholder="tenants:feature">
                        <datalist id="artisan-commands">
                            <option v-for="command in commands" :key="command.name" :value="command.name">{{ command.description }}</option>
                        </datalist>
                        <p class="invalid-feedback">{{ form.errors.command }}</p>
                        <p class="form-text">{{ description }}</p>
                    </div>
                    <div class="col-md-8">
                        <label for="arguments" class="form-label">Arguments and options</label>
                        <input id="arguments" class="form-control font-monospace" :class="{ 'is-invalid': form.errors.arguments }" v-model="form.arguments" placeholder="tenant-settings --tenant=01ABC... --on">
                        <p class="invalid-feedback">{{ form.errors.arguments }}</p>
                        <p class="form-text">Quoted like in a shell; no shell runs them. <code>--no-interaction</code> is always added.</p>
                    </div>
                </div>
            </template>

            <template v-else>
                <div class="mb-3">
                    <label for="tenant" class="form-label">Tenant</label>
                    <select id="tenant" class="form-select" :class="{ 'is-invalid': form.errors.tenant_id }" v-model="form.tenant_id">
                        <option value="">None (central)</option>
                        <option v-for="tenant in tenants" :key="tenant.id" :value="tenant.id">{{ tenant.name }} ({{ tenant.id }})</option>
                    </select>
                    <p class="invalid-feedback">{{ form.errors.tenant_id }}</p>
                </div>
                <div class="mb-3">
                    <label for="code" class="form-label">PHP</label>
                    <textarea id="code" rows="12" class="form-control font-monospace" :class="{ 'is-invalid': form.errors.code }" v-model="form.code" spellcheck="false" placeholder="echo App\Models\Tenant::count();"></textarea>
                    <p class="invalid-feedback">{{ form.errors.code }}</p>
                    <p class="form-text">Runs in a booted copy of the app (inside the tenant, if one is chosen). Print what you want to see.</p>
                </div>
            </template>

            <div class="mb-3 row align-items-end">
                <div class="col-md-4">
                    <label for="password" class="form-label">Your password</label>
                    <input id="password" type="password" class="form-control" :class="{ 'is-invalid': form.errors.password }" v-model="form.password" autocomplete="current-password" required>
                    <p class="invalid-feedback">{{ form.errors.password }}</p>
                </div>
                <div class="col-md-8">
                    <button type="submit" class="btn btn-danger" :disabled="form.processing">Run</button>
                </div>
            </div>
        </form>

        <h3 class="mb-3">History</h3>

        <Table :headers="['#', 'What', 'Tenant', 'By', 'Status', 'Exit', 'Started', '']">
            <template #rows>
                <tr v-for="run in runs.data" :key="run.id" @dblclick="router.get(show(run.id))">
                    <td class="text-center">{{ run.id }}</td>
                    <td class="font-monospace text-break">{{ run.summary }}</td>
                    <td class="text-center">{{ run.tenant?.name ?? '' }}</td>
                    <td class="text-center">{{ run.user?.username ?? '' }}</td>
                    <td class="text-center"><span class="badge" :class="statusClass[run.status]">{{ run.status }}</span></td>
                    <td class="text-center">{{ run.exit_code ?? '' }}</td>
                    <td class="text-center">{{ run.started_at ? $print.dates.timestamp(run.started_at) : '' }}</td>
                    <td class="text-center text-nowrap">
                        <a :href="show(run.id).url" class="btn btn-sm btn-outline-primary" @click.prevent="router.get(show(run.id))">Output</a>
                    </td>
                </tr>
            </template>
        </Table>

        <PaginatorLinks :paginator="runs"></PaginatorLinks>
    </Layout>
</template>
