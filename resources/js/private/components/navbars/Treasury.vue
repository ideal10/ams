<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { useAppName } from '@/shared/composables/useAppName';
import type { PrivatePageProps } from '@/private/types/PrivatePageProps';
import { index as propertiesIndex } from '@/routes/private/treasury/properties/index';
import { index as invoicesIndex } from '@/routes/private/treasury/invoices/index';
import { index as accountStatementsIndex } from '@/routes/private/treasury/account_statements/index';
import { index as massInvoiceIndex } from '@/routes/private/treasury/persuasive_invoice_generations/index';
import { index as massAccountStatementIndex } from '@/routes/private/treasury/mass_account_statement_generations/index';
import { index as propertyDataImportsIndex } from '@/routes/private/treasury/property_data_imports/index';
import { index as notificationsIndex } from '@/routes/private/treasury/notifications/index';
import { index as propertyTaxIndex } from '@/routes/private/treasury/property_tax/index';
import { index as fiscalUnitsIndex } from '@/routes/private/treasury/fiscal_units/index';
import { index as interestRatesIndex } from '@/routes/private/treasury/interest_rates/index';
import { index as propertyTypesIndex } from '@/routes/private/treasury/property_tax_settings/property_types/index';
import { index as statutesIndex } from '@/routes/private/treasury/property_tax_settings/statutes/index';
import { index as conceptsIndex } from '@/routes/private/treasury/property_tax_settings/concepts/index';
import { index as conceptRateFiltersIndex } from '@/routes/private/treasury/property_tax_settings/concept_rate_filters/index';
import { index as conceptCapsIndex } from '@/routes/private/treasury/property_tax_settings/concept_caps/index';
import { index as incentiveDiscountsIndex } from '@/routes/private/treasury/property_tax_settings/incentive_discounts/index';
import { index as interestDiscountsIndex } from '@/routes/private/treasury/property_tax_settings/interest_discounts/index';

const appName = useAppName();
const page = usePage<PrivatePageProps>();

const user = page.props.auth.user;

function isActive(href: string): boolean {
    return page.url.startsWith(href);
}

const logoutUrl = '/private/logout';
</script>

<template>
    <nav class="priv-navbar">
        <div class="priv-navbar__left">
            <span class="priv-navbar__brand">
                <span class="priv-navbar__mark">A</span>
                <span class="priv-navbar__name">{{ appName }}</span>
            </span>

            <ul class="priv-navbar__nav">
                <li class="nav-item dropdown">
                    <button
                        class="priv-nav-btn dropdown-toggle"
                        data-bs-toggle="dropdown"
                        data-bs-auto-close="outside"
                        aria-expanded="false"
                    >
                        Tesorería
                    </button>

                    <div class="dropdown-menu p-3" style="min-width: 580px;">
                        <div class="row g-0">
                            <div class="col-4">
                                <span class="priv-nav-section-label">Principal</span>
                                <span class="dropdown-item text-muted-priv disabled px-1">Pagos Electrónicos</span>
                            </div>

                            <div class="col-4">
                                <span class="priv-nav-section-label">Predial</span>
                                <Link :href="propertiesIndex()" class="dropdown-item px-1" :class="{ active: isActive(propertiesIndex()) }">Predios</Link>
                                <Link :href="invoicesIndex()" class="dropdown-item px-1" :class="{ active: isActive(invoicesIndex()) }">Facturas</Link>
                                <Link :href="accountStatementsIndex()" class="dropdown-item px-1" :class="{ active: isActive(accountStatementsIndex()) }">Estados de Cuenta</Link>
                                <Link :href="massInvoiceIndex()" class="dropdown-item px-1" :class="{ active: isActive(massInvoiceIndex()) }">Facturación Masiva</Link>
                                <Link :href="massAccountStatementIndex()" class="dropdown-item px-1" :class="{ active: isActive(massAccountStatementIndex()) }">Carteras</Link>
                                <Link :href="propertyDataImportsIndex()" class="dropdown-item px-1" :class="{ active: isActive(propertyDataImportsIndex()) }">Importaciones IGAC</Link>
                                <Link :href="notificationsIndex()" class="dropdown-item px-1" :class="{ active: isActive(notificationsIndex()) }">Notificaciones</Link>
                                <Link :href="propertyTaxIndex()" class="dropdown-item px-1" :class="{ active: isActive(propertyTaxIndex()) }">Impuesto Predial</Link>
                            </div>

                            <div class="col-4">
                                <span class="priv-nav-section-label">Parámetros</span>
                                <Link :href="fiscalUnitsIndex()" class="dropdown-item px-1" :class="{ active: isActive(fiscalUnitsIndex()) }">Unidades Fiscales</Link>
                                <Link :href="propertyTypesIndex()" class="dropdown-item px-1" :class="{ active: isActive(propertyTypesIndex()) }">Tipos de Predio</Link>
                                <Link :href="interestRatesIndex()" class="dropdown-item px-1" :class="{ active: isActive(interestRatesIndex()) }">Tasas de Interés</Link>
                                <Link :href="incentiveDiscountsIndex()" class="dropdown-item px-1" :class="{ active: isActive(incentiveDiscountsIndex()) }">Desc. Incentivo</Link>
                                <Link :href="interestDiscountsIndex()" class="dropdown-item px-1" :class="{ active: isActive(interestDiscountsIndex()) }">Desc. Mora</Link>
                                <span class="dropdown-item text-muted-priv disabled px-1">Destinos Económicos</span>
                                <Link :href="statutesIndex()" class="dropdown-item px-1" :class="{ active: isActive(statutesIndex()) }">Estatutos</Link>
                                <Link :href="conceptsIndex()" class="dropdown-item px-1" :class="{ active: isActive(conceptsIndex()) }">Tarifas</Link>
                                <Link :href="conceptRateFiltersIndex()" class="dropdown-item px-1" :class="{ active: isActive(conceptRateFiltersIndex()) }">Filtros de Tarifa</Link>
                                <Link :href="conceptCapsIndex()" class="dropdown-item px-1" :class="{ active: isActive(conceptCapsIndex()) }">Topes de Tarifa</Link>
                            </div>
                        </div>
                    </div>
                </li>
            </ul>
        </div>

        <div class="priv-navbar__right">
            <span v-if="user?.name" class="priv-navbar__user">{{ user.name }}</span>
            <Link
                :href="logoutUrl"
                method="post"
                as="button"
                class="btn btn-sm btn-outline-secondary"
            >Cerrar sesión</Link>
        </div>
    </nav>
</template>
