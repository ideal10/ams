<script setup lang="ts">
import { inject } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { useIsEmbedded } from '@/private/composables/useIsEmbedded';
import type { PrivatePageProps } from '@/private/types/PrivatePageProps';
import type { Actions } from '@/shared/actions_plugin';
import type { RouteDefinition } from '@/wayfinder';
import { index as treasuryIndex } from '@/routes/private/treasury';
import { index as invoicesIndex } from '@/routes/private/treasury/invoices/index';
import { index as accountStatementsIndex } from '@/routes/private/treasury/account_statements/index';
import { index as clearanceCertificatesIndex } from '@/routes/private/treasury/clearance_certificates/index';
import { index as manualPersuasiveInvoicesIndex } from '@/routes/private/treasury/persuasive_invoices/index';
import { index as massInvoiceIndex } from '@/routes/private/treasury/persuasive_invoice_generations/index';
import { index as massAccountStatementIndex } from '@/routes/private/treasury/mass_account_statement_generations/index';
import { index as statutesIndex } from '@/routes/private/treasury/property_tax_settings/statutes/index';
import { index as conceptsIndex } from '@/routes/private/treasury/property_tax_settings/concepts/index';
import { index as conceptRateFiltersIndex } from '@/routes/private/treasury/property_tax_settings/concept_rate_filters/index';
import { index as conceptCapsIndex } from '@/routes/private/treasury/property_tax_settings/concept_caps/index';
import { index as economicDestinationsIndex } from '@/routes/private/treasury/property_tax_settings/economic_destinations/index';
import { index as propertyTypesIndex } from '@/routes/private/treasury/property_tax_settings/property_types/index';
import { index as incentiveDiscountsIndex } from '@/routes/private/treasury/property_tax_settings/incentive_discounts/index';
import { index as interestDiscountsIndex } from '@/routes/private/treasury/property_tax_settings/interest_discounts/index';
import { edit as persuasiveInvoiceTemplateEdit } from '@/routes/private/treasury/property_tax_settings/persuasive_invoice_template';
import { index as interestRatesIndex } from '@/routes/private/treasury/interest_rates/index';
import { index as fiscalUnitsIndex } from '@/routes/private/treasury/fiscal_units/index';
import { index as propertiesIndex } from '@/routes/private/treasury/properties/index';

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

const procesosHrefs = [massInvoiceIndex(), massAccountStatementIndex()];
const parametrizacionHrefs = [
    statutesIndex(),
    conceptsIndex(),
    conceptRateFiltersIndex(),
    conceptCapsIndex(),
    economicDestinationsIndex(),
    propertyTypesIndex(),
    incentiveDiscountsIndex(),
    interestDiscountsIndex(),
    interestRatesIndex(),
    fiscalUnitsIndex(),
    persuasiveInvoiceTemplateEdit(),
];
</script>

<template>
    <li class="nav-item">
        <Link v-if="!isEmbedded" :href="treasuryIndex()" class="priv-nav-link" :class="{ active: isActive(treasuryIndex()) }">Inicio</Link>
        <button v-else type="button" class="priv-nav-link" @click="goToModuleIndex">Inicio</button>
    </li>

    <li class="nav-item">
        <Link :href="invoicesIndex()" class="priv-nav-link" :class="{ active: isActive(invoicesIndex()) }">Facturas Liquidación</Link>
    </li>

    <li class="nav-item">
        <Link :href="accountStatementsIndex()" class="priv-nav-link" :class="{ active: isActive(accountStatementsIndex()) }">Estados de Cuenta</Link>
    </li>

    <li class="nav-item">
        <Link :href="clearanceCertificatesIndex()" class="priv-nav-link" :class="{ active: isActive(clearanceCertificatesIndex()) }">Paz y Salvos</Link>
    </li>

    <li class="nav-item">
        <Link :href="manualPersuasiveInvoicesIndex()" class="priv-nav-link" :class="{ active: isActive(manualPersuasiveInvoicesIndex()) }">Facturas Persuasivas</Link>
    </li>

    <li class="nav-item dropdown">
        <button
            class="priv-nav-btn dropdown-toggle"
            :class="{ active: isActiveAny(procesosHrefs) }"
            data-bs-toggle="dropdown"
            aria-expanded="false"
        >
            Procesos
        </button>

        <div class="dropdown-menu p-2">
            <Link :href="massInvoiceIndex()" class="dropdown-item px-1" :class="{ active: isActive(massInvoiceIndex()) }">Facturación Masiva</Link>
            <Link :href="massAccountStatementIndex()" class="dropdown-item px-1" :class="{ active: isActive(massAccountStatementIndex()) }">Cartera</Link>
        </div>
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
            <Link :href="statutesIndex()" class="dropdown-item px-1" :class="{ active: isActive(statutesIndex()) }">Estatutos</Link>
            <Link :href="conceptsIndex()" class="dropdown-item px-1" :class="{ active: isActive(conceptsIndex()) }">Tarifas</Link>
            <Link :href="conceptRateFiltersIndex()" class="dropdown-item px-1" :class="{ active: isActive(conceptRateFiltersIndex()) }">Filtros de Tarifa</Link>
            <Link :href="conceptCapsIndex()" class="dropdown-item px-1" :class="{ active: isActive(conceptCapsIndex()) }">Topes de Tarifa</Link>

            <hr class="dropdown-divider">

            <Link :href="economicDestinationsIndex()" class="dropdown-item px-1" :class="{ active: isActive(economicDestinationsIndex()) }">Destinos Económicos</Link>
            <Link :href="propertyTypesIndex()" class="dropdown-item px-1" :class="{ active: isActive(propertyTypesIndex()) }">Tipos de Predio</Link>

            <hr class="dropdown-divider">

            <Link :href="incentiveDiscountsIndex()" class="dropdown-item px-1" :class="{ active: isActive(incentiveDiscountsIndex()) }">Descuentos Incentivos</Link>
            <Link :href="interestDiscountsIndex()" class="dropdown-item px-1" :class="{ active: isActive(interestDiscountsIndex()) }">Descuentos de Interés</Link>

            <hr class="dropdown-divider">

            <Link :href="interestRatesIndex()" class="dropdown-item px-1" :class="{ active: isActive(interestRatesIndex()) }">Tasas de Interés</Link>
            <Link :href="fiscalUnitsIndex()" class="dropdown-item px-1" :class="{ active: isActive(fiscalUnitsIndex()) }">Unidades Fiscales</Link>

            <hr class="dropdown-divider">

            <Link :href="persuasiveInvoiceTemplateEdit()" class="dropdown-item px-1" :class="{ active: isActive(persuasiveInvoiceTemplateEdit()) }">Plantilla Factura Persuasiva</Link>
        </div>
    </li>

    <li class="nav-item">
        <Link :href="propertiesIndex()" class="priv-nav-link" :class="{ active: isActive(propertiesIndex()) }">Predios</Link>
    </li>
</template>
