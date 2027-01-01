<script setup lang="ts">
/**
 * One request: what the person says, the users of that Financiero it may be,
 * with what differs marked, and the decision.
 */
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { account as accountPage, approve, index, refresh, refuse, show } from '@/actions/App/Http/Controllers/IdentityAccessController';
import BackLink from '@/admin/components/BackLink.vue';
import Checkbox from '@/admin/components/form/Checkbox.vue';
import InputError from '@/admin/components/form/InputError.vue';
import InputLabel from '@/admin/components/form/InputLabel.vue';
import TextArea from '@/admin/components/form/TextArea.vue';
import Modal from '@/admin/components/Modal.vue';
import PageHeader from '@/admin/components/PageHeader.vue';
import AdminLayout from '@/admin/layouts/AdminLayout.vue';
import { type AccessRequestRow, type AccountRow, STATUS_LABELS } from '@/admin/types/identity-access';

interface FinancieroUserRow {
    id: number;
    name: string;
    username: string;
    number: string;
    email: string | null;
    active: boolean;
    /** Goes back with the approval, which is refused if the user is another by then. */
    shown: string;
    /** The person typed its password right. */
    proved: boolean;
    linkedTo: { id: string; email: string } | null;
    differs: { number: boolean; name: boolean; email: boolean };
}

const props = defineProps<{
    request: AccessRequestRow & {
        message: string | null;
        reason: string | null;
        decidedBy: string | null;
        decidedAt: string | null;
        proved: string | null;
    };
    account: AccountRow;
    /** Other accounts with the same ID number. */
    sameNumber: AccountRow[];
    users: FinancieroUserRow[];
    /** Search over every user of the entity; empty shows the likely ones. */
    q: string;
    importedAt: string | null;
}>();

const search = ref(props.q);
const chosen = ref<FinancieroUserRow | null>(null);
const refusing = ref(false);
const refreshing = ref(false);
const approval = useForm({ financiero_user_id: 0, shown: '', confirmed: false });
const refusal = useForm({ reason: '' });
const isOpen = computed(() => props.request.status === 'open');
const marked = (differs: boolean): string => (differs ? 'rounded bg-amber-100 px-1 text-amber-900' : '');

const find = (): void => router.get(show.url(props.request.id), search.value ? { q: search.value } : {}, { preserveScroll: true });
const update = (): void => router.post(refresh.url(props.request.id), {}, {
    preserveScroll: true,
    onStart: () => (refreshing.value = true),
    onFinish: () => (refreshing.value = false),
});

function choose(user: FinancieroUserRow): void {
    approval.reset();
    approval.financiero_user_id = user.id;
    approval.shown = user.shown;
    chosen.value = user;
}

function submitApproval(): void {
    approval.post(approve.url(props.request.id), { onFinish: () => (chosen.value = null) });
}

function submitRefusal(): void {
    refusal.post(refuse.url(props.request.id), { onSuccess: () => (refusing.value = false) });
}
</script>

<template>
    <AdminLayout>
        <template #header>
            <PageHeader :title="__('Solicitud de :name', { name: account.name || account.email })" />
        </template>

        <BackLink :href="index.url()" />

        <div class="grid gap-6 lg:grid-cols-[20rem_1fr]">
            <div class="space-y-4">
                <dl class="card space-y-3 text-sm">
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Entidad') }}</dt>
                        <dd class="mt-0.5 font-semibold text-slate-900">{{ request.entity }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Cuenta') }}</dt>
                        <dd class="mt-0.5"><Link :href="accountPage.url(account.id)" class="text-slate-900 hover:text-emerald-700 hover:underline">{{ account.name || account.email }}</Link></dd>
                        <dd class="break-all text-slate-500">{{ account.email }}</dd>
                        <dd class="text-slate-500">{{ __('Creada el :date', { date: account.createdAt }) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Número de identificación') }}</dt>
                        <dd class="mt-0.5 tabular-nums text-slate-900">{{ account.number }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Estado') }}</dt>
                        <dd class="mt-0.5 text-slate-900">{{ __(STATUS_LABELS[request.status]) }}</dd>
                        <dd v-if="isOpen" class="text-slate-500">{{ request.createdAt }} · {{ __('vence :date', { date: request.expiresAt }) }}</dd>
                        <dd v-else-if="request.decidedAt" class="text-slate-500">{{ request.decidedAt }}<template v-if="request.decidedBy"> · {{ request.decidedBy }}</template></dd>
                        <dd v-if="request.reason" class="mt-1 text-slate-600">{{ request.reason }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Lo que escribió') }}</dt>
                        <dd class="mt-0.5 whitespace-pre-line break-words text-slate-900">{{ request.message || __('Nada.') }}</dd>
                    </div>
                </dl>

                <div v-if="sameNumber.length" class="card border-amber-200 bg-amber-50 text-sm text-amber-900">
                    <p class="font-semibold">{{ __('Otras cuentas con el mismo número') }}</p>
                    <ul class="mt-2 space-y-2">
                        <li v-for="other in sameNumber" :key="other.id">
                            <Link :href="accountPage.url(other.id)" class="break-all font-medium underline">{{ other.email }}</Link>
                            <p>{{ other.entities.length ? other.entities.join(', ') : __('Sin entidades vinculadas') }}</p>
                        </li>
                    </ul>
                </div>
            </div>

            <div class="min-w-0 space-y-4">
                <p v-if="request.proved" class="rounded-xl border border-emerald-100 bg-emerald-50 p-4 text-sm font-semibold text-emerald-800">{{ __('Escribió bien el usuario y la contraseña de :username.', { username: request.proved }) }}</p>
                <p v-if="isOpen" class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm font-medium text-amber-900">{{ __('Confirma con la entidad antes de aprobar. Llama a un teléfono que ya tengas, no al de la solicitud.') }}</p>

                <div class="card !p-4">
                    <form class="flex flex-wrap gap-3" @submit.prevent="find">
                        <input v-model="search" type="search" maxlength="100" class="field-input !w-auto min-w-0 flex-[1_1_14rem] !py-2.5" :aria-label="__('Buscar entre los usuarios de la entidad')" :placeholder="__('Buscar entre los usuarios de la entidad…')">
                        <button type="submit" class="btn-secondary !px-4 !py-2">{{ __('Buscar') }}</button>
                        <button v-if="isOpen && can('identity-access.update')" type="button" class="btn-secondary !px-4 !py-2" :disabled="refreshing" @click="update">{{ refreshing ? __('Actualizando…') : __('Actualizar usuarios') }}</button>
                    </form>
                    <p class="mt-3 text-xs text-slate-500">{{ __('Leídos de Financiero el :date. Lo resaltado no coincide con la cuenta.', { date: importedAt ?? '—' }) }}</p>
                </div>

                <p v-if="!users.length" class="card text-sm text-slate-500">{{ q ? __('Ningún usuario coincide.') : __('Ningún usuario se parece. Búscalo por nombre o usuario.') }}</p>
                <ul v-else class="divide-y divide-slate-100 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-100">
                    <li v-for="user in users" :key="user.id" class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 text-sm">
                        <div class="min-w-0">
                            <p class="font-semibold text-slate-900">
                                <span :class="marked(user.differs.name)">{{ user.name }}</span>
                                <span class="font-normal text-slate-500"> · {{ user.username }}</span>
                            </p>
                            <p class="text-slate-600">
                                <span :class="marked(user.differs.number)">{{ user.number || __('Sin número') }}</span> ·
                                <span :class="['break-all', marked(user.differs.email)]">{{ user.email || __('Sin correo') }}</span>
                            </p>
                            <p v-if="!user.active" class="text-red-700">{{ __('Inactivo en Financiero') }}</p>
                            <p v-if="user.linkedTo" class="text-slate-500">
                                {{ __('Vinculado a') }} <Link :href="accountPage.url(user.linkedTo.id)" class="break-all font-medium text-emerald-700 hover:underline">{{ user.linkedTo.email }}</Link>
                            </p>
                        </div>
                        <button v-if="isOpen && user.active && !user.linkedTo && can('identity-access.update')" type="button" class="btn-primary !px-4 !py-2" @click="choose(user)">{{ __('Aprobar con este') }}</button>
                    </li>
                </ul>

                <div v-if="isOpen && can('identity-access.update')" class="flex justify-end">
                    <button type="button" class="btn-secondary !px-4 !py-2" @click="refusing = true">{{ __('Rechazar la solicitud') }}</button>
                </div>
            </div>
        </div>

        <Modal :show="chosen !== null" max-width="lg" focusable @close="chosen = null">
            <form v-if="chosen" class="p-6" @submit.prevent="submitApproval">
                <h3 class="text-lg font-semibold text-slate-900">{{ __('¿Dar a :email el usuario :username?', { email: account.email, username: chosen.username }) }}</h3>
                <p class="mt-2 text-sm text-slate-600">{{ __('Entrará al Financiero de :entity como ese usuario, con todos sus permisos.', { entity: request.entity }) }}</p>
                <label v-if="chosen.differs.number" class="mt-4 flex items-start gap-2 rounded-xl bg-amber-50 p-3 text-sm font-medium text-amber-900">
                    <Checkbox v-model="approval.confirmed" />
                    {{ __('El número es otro. Confirmé con la entidad que es la misma persona.') }}
                </label>
                <div class="mt-6 flex justify-end gap-3">
                    <button type="button" class="btn-secondary !px-4 !py-2" @click="chosen = null">{{ __('Cancelar') }}</button>
                    <button type="submit" class="btn-primary !px-4 !py-2 disabled:pointer-events-none disabled:opacity-50" :disabled="approval.processing || (chosen.differs.number && !approval.confirmed)">{{ __('Aprobar') }}</button>
                </div>
            </form>
        </Modal>

        <Modal :show="refusing" max-width="lg" focusable @close="refusing = false">
            <form class="p-6" @submit.prevent="submitRefusal">
                <h3 class="text-lg font-semibold text-slate-900">{{ __('Rechazar la solicitud') }}</h3>
                <InputLabel for="reason" class="mt-4" :value="__('Motivo')" />
                <TextArea id="reason" v-model="refusal.reason" rows="3" maxlength="300" required />
                <p class="mt-2 text-sm text-slate-500">{{ __('La persona lo leerá. No digas si existe o no en Financiero.') }}</p>
                <InputError class="mt-2" :message="refusal.errors.reason" />
                <div class="mt-6 flex justify-end gap-3">
                    <button type="button" class="btn-secondary !px-4 !py-2" @click="refusing = false">{{ __('Cancelar') }}</button>
                    <button type="submit" class="btn-primary !px-4 !py-2" :disabled="refusal.processing">{{ __('Rechazar') }}</button>
                </div>
            </form>
        </Modal>
    </AdminLayout>
</template>
