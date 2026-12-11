<script setup lang="ts">
import type { PolicyLifetimeData } from '@/admin/types/components';

/**
 * When a data policy version was in force (PrivacyPolicyVersion::lifetime()):
 * published, and replaced by which version and when, or still current.
 * Shared by the policy's version page and each contact message's consent.
 */
defineProps<{ policy: PolicyLifetimeData }>();
</script>

<template>
    <dl class="space-y-2">
        <div>
            <dt class="text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Versión') }}</dt>
            <dd class="mt-0.5 text-slate-900">
                v{{ policy.number }}
                <span v-if="policy.isCurrent" class="ml-1 rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-700">{{ __('Vigente') }}</span>
                <span v-else-if="policy.withdrawnAt" class="ml-1 rounded-full bg-red-50 px-2 py-0.5 text-xs font-semibold text-red-700 ring-1 ring-red-200">{{ __('Retirada') }}</span>
                <span v-else class="ml-1 rounded-full bg-slate-100 px-2 py-0.5 text-xs font-semibold text-slate-600">{{ __('Reemplazada') }}</span>
            </dd>
        </div>
        <div>
            <dt class="text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Publicada') }}</dt>
            <dd class="mt-0.5 text-slate-900">{{ policy.publishedAt }}<template v-if="policy.publishedBy"> · {{ policy.publishedBy }}</template></dd>
            <dd v-if="policy.confirmedEmail" class="mt-0.5 text-xs text-slate-500">
                {{ policy.publishedIp
                    ? __('Confirmada con un código enviado a :email, desde la IP :ip.', { email: policy.confirmedEmail, ip: policy.publishedIp })
                    : __('Confirmada con un código enviado a :email.', { email: policy.confirmedEmail }) }}
            </dd>
        </div>
        <div>
            <dt class="text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Vigencia') }}</dt>
            <dd class="mt-0.5 text-slate-900">
                <template v-if="policy.withdrawnAt">{{ __('Del :from al :to, cuando se retiró', { from: policy.publishedAt, to: policy.withdrawnAt }) }}</template>
                <template v-else-if="policy.replacedAt">{{ __('Del :from al :to, cuando la reemplazó la v:number', { from: policy.publishedAt, to: policy.replacedAt, number: policy.replacedBy }) }}</template>
                <template v-else>{{ __('Desde el :from, sigue vigente', { from: policy.publishedAt }) }}</template>
            </dd>
        </div>
        <div v-if="policy.withdrawnAt">
            <dt class="text-xs font-semibold uppercase tracking-wide text-red-700">{{ __('Retiro') }}</dt>
            <dd class="mt-0.5 text-slate-900">{{ policy.withdrawnAt }}<template v-if="policy.withdrawnBy"> · {{ policy.withdrawnBy }}</template></dd>
            <dd class="mt-0.5 text-slate-700">{{ __('Motivo: :reason', { reason: policy.withdrawalReason }) }}</dd>
            <dd v-if="policy.withdrawalConfirmedEmail" class="mt-0.5 text-xs text-slate-500">{{ __('Confirmado con un código enviado a :email.', { email: policy.withdrawalConfirmedEmail }) }}</dd>
        </div>
    </dl>
</template>
