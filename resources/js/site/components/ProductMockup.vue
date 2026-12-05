<script setup lang="ts">
/**
 * Ideal.10 hero graphic: a cleaned-up, code-drawn version of a real screen
 * of the software (Presupuesto CCPET → Certificado de Disponibilidad
 * Presupuestal), in place of a screenshot. It keeps the software's own
 * layout: header with the entity, tree menu on the left, outlined toolbar
 * buttons, mint section bars and the CCPET accounts table.
 *
 * All data is sample data for a made-up "Municipio de ejemplo", so no
 * client's figures are ever shown. Decorative: hidden from screen readers,
 * with a short text description instead.
 */
import HamburgerIcon from '@/site/components/icons/HamburgerIcon.vue';

const tree = [
    { label: 'Certificado Disponibilidad Presupuestal', active: true },
    { label: 'Registro de contratos' },
    { label: 'Registro Presupuestal (RP)' },
    { label: 'Solicitud de CDP' },
];
const toolbar = [
    { label: 'Nuevo', path: 'M12 4.5v15m7.5-7.5h-15', always: true },
    { label: 'Guardar', path: 'M16.5 3.75h-9A2.25 2.25 0 0 0 5.25 6v12a2.25 2.25 0 0 0 2.25 2.25h9A2.25 2.25 0 0 0 18.75 18V6a2.25 2.25 0 0 0-2.25-2.25ZM9 3.75v4.5h6v-4.5M8.25 20.25v-6h7.5v6', always: true },
    { label: 'Buscar', path: 'm21 21-5.2-5.2m2.2-5.3a7.5 7.5 0 1 1-15 0 7.5 7.5 0 0 1 15 0Z', always: true },
    { label: 'Nueva ventana', path: 'M9 17.25v1.007a3 3 0 0 1-.879 2.122L7.5 21h9l-.621-.621A3 3 0 0 1 15 18.257V17.25m6-12V15a2.25 2.25 0 0 1-2.25 2.25H5.25A2.25 2.25 0 0 1 3 15V5.25A2.25 2.25 0 0 1 5.25 3h13.5A2.25 2.25 0 0 1 21 5.25Z', always: false },
];
const fields = [
    ['Tipo de movimiento', '201 - CREAR DOCUMENTO MOVIMIENTO', 'col-span-6 sm:col-span-4'],
    ['Solicitud', '0142', 'col-span-2'],
    ['Fecha CDP', '14/08/2026', 'col-span-2'],
    ['Fecha venc.', '13/09/2026', 'col-span-2'],
    ['Área solicitante', 'Secretaría de Obras', 'col-span-6 sm:col-span-2'],
    ['Objeto', 'Mantenimiento de la malla vial rural del municipio', 'col-span-6'],
];
const accounts = [
    { cuenta: '2.3.2.02.02.005', fuente: 'SGP Libre inversión', proyecto: '2026505100012', valor: '$60.000.000' },
    { cuenta: '2.3.2.01.01.003', fuente: 'Recursos propios', proyecto: '2026505100012', valor: '$25.000.000' },
];
</script>

<template>
    <div class="relative" data-no-reveal>
        <p class="sr-only">Ilustración de IDEAL.10: pantalla del componente Presupuesto CCPET con el formulario de Certificado de Disponibilidad Presupuestal.</p>

        <div aria-hidden="true" class="overflow-hidden rounded-2xl border border-emerald-100 bg-white text-left shadow-2xl shadow-slate-200/60 dark:border-slate-800 dark:bg-slate-900 dark:shadow-slate-950/50">
            <!-- Header: product, entity, user. -->
            <div class="flex items-center gap-3 border-b border-slate-100 px-3 py-2.5 shadow-sm dark:border-slate-800">
                <span class="hidden size-6 items-center justify-center rounded-md bg-emerald-600 text-white sm:flex">
                    <HamburgerIcon class="h-3 w-3" />
                </span>
                <img src="/assets/img/logo/ideal10.svg" alt="" class="h-7 w-auto">
                <div class="min-w-0">
                    <p class="truncate text-[11px] font-bold text-slate-800 dark:text-slate-100">IDEAL 10 SAS - Presupuesto CCPET</p>
                    <p class="hidden truncate text-[9px] text-slate-500 sm:block dark:text-slate-400">Información Digital Estratégica Administrativa en Línea</p>
                </div>
                <div class="mx-auto hidden items-center gap-2 md:flex">
                    <span class="flex size-6 items-center justify-center rounded-full bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200 dark:bg-emerald-950 dark:text-emerald-300 dark:ring-emerald-800">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M12 21v-8.25M15.75 21v-8.25M8.25 21v-8.25M3 9l9-6 9 6m-1.5 12V10.332A48.36 48.36 0 0 0 12 9.75c-2.551 0-5.056.2-7.5.582V21M3 21h18M12 6.75h.008v.008H12V6.75Z"/></svg>
                    </span>
                    <div>
                        <p class="text-[10px] font-bold uppercase text-slate-700 dark:text-slate-200">Municipio de ejemplo</p>
                        <p class="text-[9px] text-slate-500 dark:text-slate-400">NIT 800.000.000-0</p>
                    </div>
                </div>
                <div class="ml-auto flex items-center gap-2 md:ml-0">
                    <div class="hidden text-right sm:block">
                        <p class="text-[10px] font-bold text-slate-700 dark:text-slate-200">Tesorería</p>
                        <p class="text-[9px] text-slate-500 dark:text-slate-400">Perfil financiero</p>
                    </div>
                    <span class="size-6 rounded-full bg-slate-200 dark:bg-slate-700"></span>
                </div>
            </div>

            <div class="grid bg-slate-50 sm:grid-cols-[10.5rem_1fr] dark:bg-slate-950/40">
                <!-- Tree menu. -->
                <div class="hidden space-y-1 border-r border-slate-100 bg-white p-2.5 text-[10px] sm:block dark:border-slate-800 dark:bg-slate-900">
                    <p class="px-1.5 py-1 font-semibold text-slate-700 dark:text-slate-200">Inicio</p>
                    <p class="flex items-center justify-between rounded px-1.5 py-1 font-semibold text-emerald-700 dark:text-emerald-400">Procesos <span>▴</span></p>
                    <div class="ml-1.5 border-l border-slate-200 pl-1.5 dark:border-slate-700">
                        <p class="flex items-center justify-between px-1 py-1 text-emerald-700 dark:text-emerald-400">Ciclo de ejecución presupuestal <span>▴</span></p>
                        <ul class="space-y-0.5 pl-2">
                            <li v-for="item in tree" :key="item.label" :class="['rounded px-1.5 py-1 leading-tight', item.active ? 'bg-emerald-50 font-semibold text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300' : 'text-slate-500 dark:text-slate-400']">{{ item.label }}</li>
                        </ul>
                        <p class="flex items-center justify-between px-1 py-1 text-slate-600 dark:text-slate-300">Modificaciones al presupuesto <span class="text-emerald-600">▾</span></p>
                    </div>
                    <p v-for="section in ['Herramientas', 'Reportes']" :key="section" class="flex items-center justify-between border-t border-slate-100 px-1.5 pt-1.5 font-semibold text-slate-700 dark:border-slate-800 dark:text-slate-200">{{ section }} <span class="text-emerald-600">▾</span></p>
                    <p class="border-t border-slate-100 px-1.5 pt-1.5 font-semibold text-slate-700 dark:border-slate-800 dark:text-slate-200">Ayuda</p>
                </div>

                <div class="min-w-0 space-y-2.5 p-2.5 sm:p-3">
                    <!-- Toolbar. -->
                    <div class="flex items-center gap-1.5 rounded-lg bg-white p-1.5 shadow-sm ring-1 ring-slate-100 dark:bg-slate-900 dark:ring-slate-800">
                        <span v-for="button in toolbar" :key="button.label" :class="[button.always ? 'flex' : 'hidden lg:flex', 'items-center gap-1 rounded-md px-2 py-1 text-[10px] font-medium text-slate-700 ring-1 ring-emerald-300 dark:text-slate-200 dark:ring-emerald-700', button.label === 'Guardar' ? 'mock-save' : '']">
                            {{ button.label }}
                            <svg class="h-3 w-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" :d="button.path"/></svg>
                        </span>
                        <span class="ml-auto hidden w-24 rounded-md px-2 py-1 text-[10px] text-slate-400 ring-1 ring-slate-200 sm:block dark:ring-slate-700">Buscar</span>
                    </div>

                    <!-- Form. -->
                    <div class="overflow-hidden rounded-lg bg-white ring-1 ring-slate-100 dark:bg-slate-900 dark:ring-slate-800">
                        <p class="bg-emerald-50 px-2.5 py-1.5 text-[11px] font-bold text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300">Certificado de Disponibilidad Presupuestal</p>
                        <div class="grid grid-cols-6 gap-x-2 gap-y-1.5 p-2.5 text-[9px]">
                            <label v-for="[label, value, span] in fields" :key="label" :class="[span, 'block']">
                                <span class="mb-0.5 block text-slate-500 dark:text-slate-400">{{ label }}</span>
                                <span class="block truncate rounded border border-slate-200 bg-white px-1.5 py-1 text-[10px] text-slate-800 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">{{ value }}</span>
                            </label>
                        </div>

                        <p class="bg-emerald-50 px-2.5 py-1.5 text-[11px] font-bold text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300">Cuenta CCPET y clasificadores complementarios</p>
                        <table class="w-full text-[9px]">
                            <thead>
                                <tr class="border-b border-slate-100 text-left text-slate-600 dark:border-slate-800 dark:text-slate-300">
                                    <th class="px-2.5 py-1.5 font-semibold">Cuenta CCPET</th>
                                    <th class="px-2 py-1.5 font-semibold">Fuente</th>
                                    <th class="hidden px-2 py-1.5 font-semibold sm:table-cell">Proyecto</th>
                                    <th class="px-2.5 py-1.5 text-right font-semibold">Valor</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="row in accounts" :key="row.cuenta" class="border-b border-slate-100 text-slate-700 dark:border-slate-800 dark:text-slate-200">
                                    <td class="px-2.5 py-1.5 font-mono">{{ row.cuenta }}</td>
                                    <td class="px-2 py-1.5">{{ row.fuente }}</td>
                                    <td class="hidden px-2 py-1.5 font-mono sm:table-cell">{{ row.proyecto }}</td>
                                    <td class="px-2.5 py-1.5 text-right">{{ row.valor }}</td>
                                </tr>
                                <tr>
                                    <td colspan="4" class="px-2.5 py-1.5 text-right text-[10px] font-bold text-slate-800 dark:text-slate-100">TOTAL: $85.000.000</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
