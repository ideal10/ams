<script setup lang="ts">
/**
 * Financiero → Acceso a Financiero: people waiting for an operator to approve
 * their access, and a search of the accounts and their links.
 */
import { Link, router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import { account, index, show } from '@/actions/App/Http/Controllers/IdentityAccessController';
import AdminIcon from '@/admin/components/AdminIcon.vue';
import PageHeader from '@/admin/components/PageHeader.vue';
import AdminLayout from '@/admin/layouts/AdminLayout.vue';
import { type AccessRequestRow, type AccountRow, type RequestStatus, STATUS_LABELS } from '@/admin/types/identity-access';

const props = defineProps<{
    requests: AccessRequestRow[];
    /** Laravel's pagination markup, or null on a single page. */
    pagination: string | null;
    status: RequestStatus;
    q: string;
    /** null: nothing searched. */
    accounts: AccountRow[] | null;
}>();

const form = reactive({ q: props.q, status: props.status });

function filter(): void {
    router.get(index.url(), { ...(form.q && { q: form.q }), status: form.status });
}

// The pagination is Laravel's markup: follow its links without a full reload.
function followPage(event: MouseEvent): void {
    const link = (event.target as Element | null)?.closest('a[href]');

    if (link) {
        event.preventDefault();
        router.visit(link.getAttribute('href') ?? '');
    }
}
</script>

<template>
    <AdminLayout>
        <template #header>
            <PageHeader :title="__('Acceso a Financiero')" />
        </template>

        <form method="GET" :action="index.url()" class="card mb-6 !p-4" @submit.prevent="filter">
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_auto]">
                <label class="relative block">
                    <span class="sr-only">{{ __('Buscar') }}</span>
                    <span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-slate-400">
                        <AdminIcon name="magnifying-glass" class="h-4 w-4" />
                    </span>
                    <input v-model="form.q" type="search" name="q" maxlength="100" :placeholder="__('Buscar cuentas por nombre, correo, número o usuario…')" class="field-input !py-2.5 pl-10">
                </label>

                <select v-model="form.status" name="status" class="field-input !py-2.5" :aria-label="__('Solicitudes')" @change="filter">
                    <option v-for="(label, value) in STATUS_LABELS" :key="value" :value="value">{{ __(label) }}</option>
                </select>

                <button type="submit" class="btn-primary !px-5 !py-2.5">{{ __('Buscar') }}</button>
            </div>
        </form>

        <section v-if="accounts" class="mb-8">
            <h2 class="mb-3 text-sm font-bold text-slate-900">{{ __('Cuentas') }}</h2>
            <p v-if="!accounts.length" class="card text-sm text-slate-500">{{ __('Ninguna cuenta coincide.') }}</p>
            <ul v-else class="divide-y divide-slate-100 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-100">
                <li v-for="row in accounts" :key="row.id" class="px-5 py-4 text-sm">
                    <Link :href="account.url(row.id)" class="font-semibold text-slate-900 hover:underline">{{ row.name || row.email }}</Link>
                    <p class="text-slate-500">{{ row.email }} · {{ row.number ?? __('Sin número') }}<template v-if="row.entities.length"> · {{ row.entities.join(', ') }}</template></p>
                </li>
            </ul>
        </section>

        <h2 class="mb-3 text-sm font-bold text-slate-900">{{ __('Solicitudes') }}: {{ __(STATUS_LABELS[status]) }}</h2>
        <div v-if="!requests.length" class="card flex flex-col items-center py-16 text-center">
            <span class="icon-tile h-14 w-14"><AdminIcon name="key" class="h-7 w-7" /></span>
            <p class="mt-4 font-semibold text-slate-900">{{ __('No hay solicitudes en este estado.') }}</p>
        </div>
        <template v-else>
            <ol class="divide-y divide-slate-100 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-100">
                <li v-for="request in requests" :key="request.id" class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-5 py-4 text-sm">
                    <div class="min-w-0">
                        <Link :href="show.url(request.id)" class="font-semibold text-slate-900 hover:underline">{{ request.name || request.email }}</Link>
                        <span class="text-slate-400"> · </span><span class="text-slate-600">{{ request.entity }}</span>
                        <p class="truncate text-xs text-slate-500">{{ request.email }}</p>
                    </div>
                    <p class="text-xs tabular-nums text-slate-400">{{ request.createdAt }}<template v-if="request.status === 'open'"> · {{ __('vence :date', { date: request.expiresAt }) }}</template></p>
                </li>
            </ol>
            <div v-if="pagination" class="mt-6" @click="followPage" v-html="pagination"></div>
        </template>
    </AdminLayout>
</template>
