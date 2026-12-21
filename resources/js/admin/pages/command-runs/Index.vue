<script setup lang="ts">
/**
 * Sistema → Ejecutar comandos: runs an artisan command or a PHP script on the
 * server through the queue (AdminCommandRunController), and lists every run.
 * Only reachable when the runner is enabled for this user
 * (EnsureCommandRunnerIsAvailable); each run asks for the user's password.
 */
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import { show, store } from '@/actions/App/Http/Controllers/AdminCommandRunController';
import AdminIcon from '@/admin/components/AdminIcon.vue';
import PageHeader from '@/admin/components/PageHeader.vue';
import InputError from '@/admin/components/form/InputError.vue';
import AdminLayout from '@/admin/layouts/AdminLayout.vue';
import { openRow } from '@/admin/lib/admin';
import type { AdminCommandKind, AdminCommandRun } from '@/admin/types/models/AdminCommandRun';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import { formatRunTime, runStatusLabels, runStatusStyles } from './status';

const props = defineProps<{
    runs: LengthAwarePaginator<AdminCommandRun>;
    commands: { name: string; description: string }[];
    tenants: { id: string; name: string }[];
    rerun: { kind: AdminCommandKind; command: string | null; arguments: string | null; code: string | null; tenant_id: string | null } | null;
}>();

const form = useForm({
    kind: (props.rerun?.kind ?? 'artisan') as AdminCommandKind,
    command: props.rerun?.command ?? '',
    arguments: props.rerun?.arguments ?? '',
    code: props.rerun?.code ?? '',
    tenant_id: props.rerun?.tenant_id ?? '',
    password: '',
});

const description = computed(() => props.commands.find((command) => command.name === form.command)?.description ?? '');

function submit(): void {
    form.transform((data) => ({ ...data, tenant_id: data.tenant_id || null }))
        .post(store.url(), { onFinish: () => form.reset('password') });
}

const kindOption = 'flex flex-1 cursor-pointer items-start gap-3 rounded-xl border border-slate-200 p-3 text-sm has-[:checked]:border-emerald-300 has-[:checked]:bg-emerald-50/60';
</script>

<template>
    <AdminLayout>
        <template #header>
            <PageHeader :title="__('Ejecutar comandos')" />
        </template>

        <form class="card mb-6 space-y-5" @submit.prevent="submit">
            <p class="text-sm text-slate-500">{{ __('Se ejecuta en el servidor como el usuario de la aplicación, a través de la cola. Cada ejecución queda abajo con su salida.') }}</p>

            <div class="flex flex-col gap-3 sm:flex-row">
                <label :class="kindOption">
                    <input v-model="form.kind" type="radio" value="artisan" class="mt-1">
                    <span><span class="font-semibold text-slate-900">{{ __('Comando artisan') }}</span><span class="block text-slate-500">{{ __('Un comando de la aplicación con sus argumentos.') }}</span></span>
                </label>
                <label :class="kindOption">
                    <input v-model="form.kind" type="radio" value="php" class="mt-1">
                    <span><span class="font-semibold text-slate-900">{{ __('Script PHP') }}</span><span class="block text-slate-500">{{ __('Código PHP en una copia arrancada de la aplicación.') }}</span></span>
                </label>
            </div>

            <div v-if="form.kind === 'artisan'" class="grid gap-4 md:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]">
                <div>
                    <label for="command" class="field-label">{{ __('Comando') }}</label>
                    <input id="command" v-model="form.command" list="artisan-commands" class="field-input font-mono" autocomplete="off" spellcheck="false" placeholder="tenants:feature">
                    <datalist id="artisan-commands">
                        <option v-for="command in commands" :key="command.name" :value="command.name">{{ command.description }}</option>
                    </datalist>
                    <InputError :message="form.errors.command" class="mt-2" />
                    <p v-if="description" class="mt-2 text-xs text-slate-500">{{ description }}</p>
                </div>
                <div>
                    <label for="arguments" class="field-label">{{ __('Argumentos y opciones') }}</label>
                    <input id="arguments" v-model="form.arguments" class="field-input font-mono" autocomplete="off" spellcheck="false" placeholder="tenant-settings --tenant=01ABC... --on">
                    <InputError :message="form.errors.arguments" class="mt-2" />
                    <p class="mt-2 text-xs text-slate-500">{{ __('Entre comillas como en una terminal; no se ejecuta ninguna terminal. Siempre se agrega --no-interaction.') }}</p>
                </div>
            </div>

            <div v-else class="space-y-4">
                <div>
                    <label for="tenant" class="field-label">{{ __('Tenant') }}</label>
                    <select id="tenant" v-model="form.tenant_id" class="field-input">
                        <option value="">{{ __('Ninguno (central)') }}</option>
                        <option v-for="tenant in tenants" :key="tenant.id" :value="tenant.id">{{ tenant.name }} ({{ tenant.id }})</option>
                    </select>
                    <InputError :message="form.errors.tenant_id" class="mt-2" />
                </div>
                <div>
                    <label for="code" class="field-label">PHP</label>
                    <textarea id="code" v-model="form.code" rows="12" class="field-input font-mono text-sm" spellcheck="false" placeholder="echo App\Models\Tenant::count();"></textarea>
                    <InputError :message="form.errors.code" class="mt-2" />
                    <p class="mt-2 text-xs text-slate-500">{{ __('Se ejecuta en una copia arrancada de la aplicación (dentro del tenant, si se elige uno). Imprima lo que quiera ver.') }}</p>
                </div>
            </div>

            <div class="flex flex-col gap-4 border-t border-slate-100 pt-5 sm:flex-row sm:items-end">
                <div class="sm:w-72">
                    <label for="password" class="field-label">{{ __('Su contraseña') }}</label>
                    <input id="password" v-model="form.password" type="password" class="field-input" autocomplete="current-password" required>
                    <InputError :message="form.errors.password" class="mt-2" />
                </div>
                <button type="submit" class="btn-danger !px-5 !py-2.5" :disabled="form.processing">
                    <AdminIcon name="command-line" class="h-4 w-4" />
                    {{ __('Ejecutar') }}
                </button>
            </div>
        </form>

        <h2 class="mb-3 text-lg font-bold text-slate-900">{{ __('Historial') }}</h2>

        <div class="card relative overflow-x-auto p-0">
            <table class="min-w-full divide-y divide-slate-100">
                <thead class="bg-emerald-50/60">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">#</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Qué') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Tenant') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Por') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Estado') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Comienzo') }}</th>
                        <th class="px-6 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="run in runs.data" :key="run.id" class="cursor-pointer hover:bg-emerald-50/40" @dblclick="openRow($event, show.url(run.id))">
                        <td class="px-6 py-4 text-sm tabular-nums text-slate-500">{{ run.id }}</td>
                        <td class="max-w-md break-all px-6 py-4 font-mono text-xs text-slate-900">{{ run.summary }}</td>
                        <td class="px-6 py-4 text-sm text-slate-700">{{ run.tenant?.name ?? '—' }}</td>
                        <td class="px-6 py-4 text-sm text-slate-700">{{ run.user?.username ?? '—' }}</td>
                        <td class="whitespace-nowrap px-6 py-4 text-sm">
                            <span :class="['rounded-full px-2 py-0.5 text-xs font-semibold ring-1', runStatusStyles[run.status]]">{{ __(runStatusLabels[run.status]) }}</span>
                            <span v-if="run.exit_code !== null" class="ml-2 text-xs tabular-nums text-slate-500">{{ __('código :code', { code: run.exit_code }) }}</span>
                        </td>
                        <td class="whitespace-nowrap px-6 py-4 text-sm tabular-nums text-slate-500">{{ formatRunTime(run.started_at) }}</td>
                        <td class="whitespace-nowrap px-6 py-4 text-right text-sm">
                            <Link :href="show.url(run.id)" class="link-arrow text-xs">{{ __('Ver salida') }}</Link>
                        </td>
                    </tr>
                    <tr v-if="!runs.data.length">
                        <td colspan="7" class="px-6 py-10 text-center text-sm text-slate-500">{{ __('Todavía no se ha ejecutado nada.') }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <nav v-if="runs.prev_page_url || runs.next_page_url" class="mt-4 flex items-center justify-between text-sm text-slate-500" :aria-label="__('Paginación')">
            <button type="button" class="btn-secondary !px-4 !py-2" :disabled="!runs.prev_page_url" @click="runs.prev_page_url && router.get(runs.prev_page_url)">{{ __('Anterior') }}</button>
            <span class="tabular-nums">{{ __(':from-:to de :total', { from: runs.from ?? 0, to: runs.to ?? 0, total: runs.total }) }}</span>
            <button type="button" class="btn-secondary !px-4 !py-2" :disabled="!runs.next_page_url" @click="runs.next_page_url && router.get(runs.next_page_url)">{{ __('Siguiente') }}</button>
        </nav>
    </AdminLayout>
</template>
