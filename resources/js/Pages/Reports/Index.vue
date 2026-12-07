<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import { formatMoney, severityStyles } from '@/helpers';

const props = defineProps({ report: Object, familyUsers: Array, filters: Object, usdRate: Number });

const totals = computed(() => props.report.totals ?? {});
const findings = computed(() => props.report.findings ?? []);
const monthly = computed(() => props.report.monthly ?? []);

const style = (severity) => severityStyles[severity] ?? severityStyles.info;

// Escala comun para que las barras de ingresos y gastos sean comparables.
const peak = computed(() => Math.max(1, ...monthly.value.flatMap(m => [m.income, m.spend])));

const setFilter = (patch) => {
    router.get(route('reports.index'), { ...props.filters, ...patch }, { preserveState: true });
};

const monthLabel = (ym) => {
    if (!ym) return '';
    const [y, m] = ym.split('-');
    return new Date(+y, +m - 1, 1).toLocaleDateString('es-AR', { month: 'short', year: '2-digit' });
};

const savingsRateColor = computed(() => {
    const rate = totals.value.savings_rate;
    if (rate === null || rate === undefined) return 'text-gray-400';
    if (rate < 0) return 'text-rose-600';
    if (rate < 10) return 'text-amber-600';
    return 'text-emerald-600';
});

// Las claves que vienen en numbers son snake_case: se muestran legibles.
const prettyKey = (key) => key.replaceAll('_', ' ');

const isMoneyKey = (key) => !/porcentaje|dias|meses|cantidad|count/.test(key);

const renderValue = (key, value) => {
    if (value === null || value === undefined) return '-';
    if (typeof value === 'number') {
        if (/porcentaje/.test(key)) return value + '%';
        if (/dias|meses_cubiertos|meses/.test(key)) return value;
        return isMoneyKey(key) ? formatMoney(value) : value;
    }
    return value;
};

const scalarEntries = (numbers) => Object.entries(numbers ?? {}).filter(([, v]) => v === null || typeof v !== 'object');
const listEntries = (numbers) => Object.entries(numbers ?? {}).filter(([, v]) => Array.isArray(v));
</script>

<template>
    <Head title="Reportes" />
    <AuthenticatedLayout>
        <div class="space-y-6 pb-28">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold text-gray-800">Reportes</h1>
                    <p class="text-sm text-gray-500 mt-1">Diagnostico calculado con tus datos: donde se va la plata y que conviene cambiar</p>
                </div>
                <div class="flex gap-2">
                    <select :value="filters.filter_user" @change="setFilter({ filter_user: $event.target.value })"
                        class="text-sm rounded-xl border-gray-200">
                        <option value="all">Toda la familia</option>
                        <option v-for="u in familyUsers" :key="u.id" :value="u.id">{{ u.name }}</option>
                    </select>
                    <select :value="filters.months" @change="setFilter({ months: $event.target.value })"
                        class="text-sm rounded-xl border-gray-200">
                        <option :value="3">3 meses</option>
                        <option :value="6">6 meses</option>
                        <option :value="12">12 meses</option>
                    </select>
                </div>
            </div>

            <!-- Resumen -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="bg-white rounded-2xl p-5 shadow-sm border border-gray-100">
                    <p class="text-xs text-gray-500">Ingreso mensual promedio</p>
                    <p class="text-xl font-bold text-gray-800 mt-1">{{ formatMoney(totals.avg_monthly_income) }}</p>
                </div>
                <div class="bg-white rounded-2xl p-5 shadow-sm border border-gray-100">
                    <p class="text-xs text-gray-500">Gasto mensual promedio</p>
                    <p class="text-xl font-bold text-gray-800 mt-1">{{ formatMoney(totals.avg_monthly_spend) }}</p>
                </div>
                <div class="bg-white rounded-2xl p-5 shadow-sm border border-gray-100">
                    <p class="text-xs text-gray-500">Ahorro mensual promedio</p>
                    <p class="text-xl font-bold mt-1" :class="(totals.avg_monthly_net ?? 0) < 0 ? 'text-rose-600' : 'text-gray-800'">
                        {{ formatMoney(totals.avg_monthly_net) }}
                    </p>
                </div>
                <div class="bg-white rounded-2xl p-5 shadow-sm border border-gray-100">
                    <p class="text-xs text-gray-500">Tasa de ahorro</p>
                    <p class="text-xl font-bold mt-1" :class="savingsRateColor">
                        {{ totals.savings_rate !== null && totals.savings_rate !== undefined ? totals.savings_rate + '%' : 'sin datos' }}
                    </p>
                </div>
            </div>

            <!-- Ingresos vs gastos -->
            <div v-if="monthly.length" class="bg-white rounded-2xl p-5 sm:p-6 shadow-sm border border-gray-100">
                <div class="flex items-center justify-between flex-wrap gap-2">
                    <h2 class="font-semibold text-gray-800">Ingresos y gastos por mes</h2>
                    <div class="flex items-center gap-4 text-xs text-gray-500">
                        <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded bg-emerald-400"></span>Ingresos</span>
                        <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded bg-rose-400"></span>Gastos</span>
                    </div>
                </div>
                <div class="mt-5 flex items-end gap-3 sm:gap-5 overflow-x-auto pb-2">
                    <div v-for="m in monthly" :key="m.month" class="flex-1 min-w-[56px]">
                        <div class="flex items-end justify-center gap-1 h-36">
                            <div class="w-1/2 bg-emerald-400 rounded-t-md transition-all" :style="{ height: (m.income / peak * 100) + '%' }" :title="'Ingresos: ' + formatMoney(m.income)"></div>
                            <div class="w-1/2 bg-rose-400 rounded-t-md transition-all" :style="{ height: (m.spend / peak * 100) + '%' }" :title="'Gastos: ' + formatMoney(m.spend)"></div>
                        </div>
                        <p class="text-center text-xs text-gray-500 mt-2 capitalize">{{ monthLabel(m.month) }}</p>
                        <p class="text-center text-xs font-semibold" :class="m.net < 0 ? 'text-rose-600' : 'text-emerald-600'">
                            {{ m.net < 0 ? '' : '+' }}{{ Math.round(m.net / 1000) }}k
                        </p>
                    </div>
                </div>
                <p class="text-xs text-gray-400 mt-3">{{ report.period.note }}</p>
            </div>

            <!-- Hallazgos -->
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h2 class="font-semibold text-gray-800">
                    Hallazgos
                    <span class="text-sm font-normal text-gray-400">
                        ({{ findings.length }} sobre {{ report.period.months_analysed }} meses cerrados)
                    </span>
                </h2>
            </div>

            <div v-if="!findings.length" class="bg-white rounded-2xl p-10 shadow-sm border border-gray-100 text-center">
                <p class="text-gray-800 font-semibold">Todavia no hay suficientes datos para un diagnostico</p>
                <p class="text-sm text-gray-500 mt-2">Carga algunos meses de ingresos y gastos y aca aparece que conviene corregir.</p>
            </div>

            <div v-for="f in findings" :key="f.key" class="bg-white rounded-2xl p-5 sm:p-6 shadow-sm border" :class="style(f.severity).ring">
                <div class="flex items-start gap-3">
                    <span :class="style(f.severity).chip" class="text-xs px-2.5 py-1 rounded-full font-semibold flex-shrink-0">
                        {{ style(f.severity).label }}
                    </span>
                    <div class="min-w-0 flex-1">
                        <h3 class="font-semibold text-gray-800">{{ f.title }}</h3>
                        <p class="text-sm text-gray-600 mt-1">{{ f.detail }}</p>

                        <!-- Numeros con los que se concluyo -->
                        <div v-if="scalarEntries(f.numbers).length" class="mt-3 grid grid-cols-2 sm:grid-cols-3 gap-2">
                            <div v-for="[key, value] in scalarEntries(f.numbers)" :key="key" class="bg-gray-50 rounded-xl px-3 py-2">
                                <p class="text-xs text-gray-500 capitalize">{{ prettyKey(key) }}</p>
                                <p class="text-sm font-semibold text-gray-700">{{ renderValue(key, value) }}</p>
                            </div>
                        </div>

                        <!-- Detalle en listas (gastos recurrentes, presupuestos, etc) -->
                        <div v-for="[key, rows] in listEntries(f.numbers)" :key="key" class="mt-3">
                            <p class="text-xs text-gray-500 capitalize mb-1">{{ prettyKey(key) }}</p>
                            <div class="space-y-1">
                                <div v-for="(row, i) in rows" :key="i" class="flex flex-wrap gap-x-3 gap-y-1 text-xs bg-gray-50 rounded-lg px-3 py-2">
                                    <span v-for="[k, v] in Object.entries(row)" :key="k" class="text-gray-600">
                                        <span class="text-gray-400 capitalize">{{ prettyKey(k) }}:</span>
                                        {{ renderValue(k, v) }}
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div v-if="f.suggestion" class="mt-3 flex gap-2 bg-indigo-50 rounded-xl px-3 py-2.5">
                            <svg class="w-4 h-4 text-indigo-500 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z" /></svg>
                            <p class="text-sm text-indigo-900">{{ f.suggestion }}</p>
                        </div>
                    </div>
                </div>
            </div>

            <p class="text-xs text-gray-400">
                Todo esto se puede pedir por chat: "en que estamos fallando", "que suscripciones tengo", "me alcanza el colchon".
            </p>
        </div>
    </AuthenticatedLayout>
</template>
