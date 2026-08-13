<script setup lang="ts">
import { inject } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { useIsEmbedded } from '@/private/composables/useIsEmbedded';
import type { PrivatePageProps } from '@/private/types/PrivatePageProps';
import type { Actions } from '@/shared/actions_plugin';
import type { RouteDefinition } from '@/wayfinder';
import { index as icaTaxIndex } from '@/routes/private/treasury/ica_tax/index';
import { index as icaEconomicActivitiesIndex } from '@/routes/private/treasury/ica_tax_settings/economic_activities/index';
import { index as icaRateSettingsIndex } from '@/routes/private/treasury/ica_tax_settings/rate_settings/index';
import { index as icaSanctionsIndex } from '@/routes/private/treasury/ica_tax_settings/sanctions/index';

const page = usePage<PrivatePageProps>();
const isEmbedded = useIsEmbedded();
const $actions = inject<Actions>('$actions');

function isActive(route: RouteDefinition<'get'>): boolean {
    return page.url.startsWith(route.url);
}

function isActiveAny(routes: RouteDefinition<'get'>[]): boolean {
    return routes.some(isActive);
}

function goToModuleIndex() {
    $actions?.topPostAction('goToModuleIndex');
}

const parametrizacionHrefs = [
    icaEconomicActivitiesIndex(),
    icaRateSettingsIndex(),
    icaSanctionsIndex(),
];
</script>

<template>
    <li class="nav-item">
        <Link v-if="!isEmbedded" :href="icaTaxIndex()" class="priv-nav-link" :class="{ active: isActive(icaTaxIndex()) }">Inicio</Link>
        <button v-else type="button" class="priv-nav-link" @click="goToModuleIndex">Inicio</button>
    </li>

    <li class="nav-item dropdown">
        <button
            class="priv-nav-btn dropdown-toggle"
            :class="{ active: isActiveAny(parametrizacionHrefs) }"
            data-bs-toggle="dropdown"
            aria-expanded="false"
        >
            Parametrización
        </button>

        <div class="dropdown-menu p-2">
            <Link :href="icaEconomicActivitiesIndex()" class="dropdown-item px-1" :class="{ active: isActive(icaEconomicActivitiesIndex()) }">Actividades CIIU</Link>
            <Link :href="icaRateSettingsIndex()" class="dropdown-item px-1" :class="{ active: isActive(icaRateSettingsIndex()) }">Tarifas ICA</Link>
            <Link :href="icaSanctionsIndex()" class="dropdown-item px-1" :class="{ active: isActive(icaSanctionsIndex()) }">Sanciones ICA</Link>
        </div>
    </li>
</template>
