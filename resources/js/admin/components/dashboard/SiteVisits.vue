<script setup lang="ts">
/**
 * "Visitas del sitio": first-party, cookieless stats of the public site
 * (App\Site\Support\VisitStats), prepared by the dashboard. Chart: one
 * series in emerald-600 (passes 3:1 on white), bars <= 24px with 4px rounded
 * tops and a 2px gap, a tooltip per bar, and a table view.
 */
import type { SiteVisitsData } from '@/admin/types/components';

defineProps<{ visits: SiteVisitsData }>();
</script>

<template>
    <div class="card">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <h3 class="font-bold text-slate-900">{{ __('Visitas del sitio') }}</h3>
            <p class="text-xs text-slate-500">{{ __('Últimos :days días · sin cookies, no cuenta bots ni usuarios del panel', { days: visits.days }) }}</p>
        </div>

        <div v-if="!visits.has" class="mt-5 rounded-xl border-2 border-dashed border-slate-200 px-6 py-10 text-center">
            <p class="font-semibold text-slate-900">{{ __('Todavía no hay visitas registradas.') }}</p>
            <p class="mt-1 text-sm text-slate-500">{{ __('Se cuentan desde que esta versión del sitio está publicada.') }}</p>
        </div>
        <template v-else>
            <!-- Headline numbers -->
            <dl class="mt-5 grid grid-cols-3 gap-2 sm:gap-4">
                <div v-for="tile in visits.tiles" :key="tile.label" class="rounded-xl bg-slate-50 px-3 py-3 sm:px-4">
                    <dt class="text-xs font-medium text-slate-500">{{ tile.label }}</dt>
                    <dd class="mt-1 flex flex-wrap items-baseline gap-x-2">
                        <span class="text-xl font-extrabold text-slate-900 sm:text-2xl">{{ tile.value }}</span>
                        <span v-if="tile.delta" :class="['text-xs font-semibold', tile.delta.up ? 'text-emerald-700' : 'text-slate-500']">{{ tile.delta.up ? '▲' : '▼' }} {{ tile.delta.pct }}%</span>
                    </dd>
                </div>
            </dl>
            <p class="mt-2 text-xs text-slate-400">{{ __('El porcentaje compara con los :days días anteriores.', { days: visits.days }) }}</p>

            <!-- Daily views -->
            <div class="mt-6">
                <p class="mb-2 text-xs font-semibold text-slate-500">{{ __('Páginas vistas por día') }}</p>
                <div class="flex gap-2">
                    <div class="flex h-40 flex-col justify-between text-right text-[10px] leading-none text-slate-400" aria-hidden="true">
                        <span>{{ visits.top }}</span><span>{{ visits.half }}</span><span>0</span>
                    </div>
                    <div class="relative flex-1">
                        <div class="pointer-events-none absolute inset-0 flex flex-col justify-between" aria-hidden="true">
                            <span class="border-t border-slate-100"></span><span class="border-t border-slate-100"></span><span class="border-t border-slate-200"></span>
                        </div>
                        <div class="relative flex h-40 items-end gap-[2px]">
                            <div v-for="(bar, i) in visits.bars" :key="i" class="group relative flex h-full flex-1 items-end justify-center" tabindex="0" :aria-label="bar.label">
                                <span v-if="bar.height !== null" class="block w-full max-w-6 rounded-t bg-emerald-600 transition group-hover:bg-emerald-700" :style="{ height: `${bar.height}%` }"></span>
                                <span class="pointer-events-none absolute bottom-full left-1/2 z-10 mb-1 hidden -translate-x-1/2 whitespace-nowrap rounded-md bg-slate-900 px-2 py-1 text-[11px] text-white shadow-lg group-hover:block group-focus:block">
                                    <span class="font-semibold">{{ bar.date }}</span><br>
                                    {{ bar.detail }}
                                </span>
                            </div>
                        </div>
                        <div class="mt-1.5 flex justify-between text-[10px] text-slate-400" aria-hidden="true">
                            <span>{{ visits.axis.first }}</span>
                            <span>{{ visits.axis.middle }}</span>
                            <span>{{ __('Hoy') }}</span>
                        </div>
                    </div>
                </div>

                <details class="mt-3 text-sm">
                    <summary class="cursor-pointer text-xs font-semibold text-emerald-700 hover:underline">{{ __('Ver los datos por día') }}</summary>
                    <div class="mt-2 max-h-60 overflow-y-auto rounded-lg ring-1 ring-slate-100">
                        <table class="w-full text-left text-xs">
                            <thead class="sticky top-0 bg-slate-50 text-slate-500">
                                <tr><th class="px-3 py-2 font-semibold">{{ __('Día') }}</th><th class="px-3 py-2 text-right font-semibold">{{ __('Páginas vistas') }}</th><th class="px-3 py-2 text-right font-semibold">{{ __('Visitantes') }}</th></tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 text-slate-700">
                                <tr v-for="(bar, i) in [...visits.bars].reverse()" :key="i"><td class="px-3 py-1.5">{{ bar.date }}</td><td class="px-3 py-1.5 text-right tabular-nums">{{ bar.views }}</td><td class="px-3 py-1.5 text-right tabular-nums">{{ bar.visitors }}</td></tr>
                            </tbody>
                        </table>
                    </div>
                </details>
            </div>

            <!-- Breakdowns: one hue, bar length = share of the top row -->
            <div class="mt-6 grid grid-cols-1 gap-6 border-t border-slate-100 pt-6 md:grid-cols-3">
                <div v-for="list in visits.lists" :key="list.title">
                    <p class="text-xs font-semibold text-slate-500">{{ list.title }}</p>
                    <ul class="mt-3 space-y-2.5">
                        <li v-for="row in list.rows" :key="row.label">
                            <div class="flex items-baseline justify-between gap-3 text-sm">
                                <span class="truncate text-slate-700">{{ row.label }}</span>
                                <span class="shrink-0 font-semibold tabular-nums text-slate-900">{{ row.count }}{{ row.suffix }}</span>
                            </div>
                            <div class="mt-1 h-1.5 rounded-full bg-slate-100"><div class="h-1.5 rounded-full bg-emerald-600" :style="{ width: `${row.width}%` }"></div></div>
                        </li>
                        <li v-if="!list.rows.length" class="text-sm text-slate-400">—</li>
                    </ul>
                </div>
            </div>
        </template>
    </div>
</template>
