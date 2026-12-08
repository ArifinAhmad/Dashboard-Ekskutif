<script setup>
import axios from 'axios';
import VueApexCharts from 'vue3-apexcharts';
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import { ArrowPathIcon, BanknotesIcon, BuildingOffice2Icon, Cog6ToothIcon, ExclamationTriangleIcon, UserGroupIcon, XMarkIcon } from '@heroicons/vue/24/outline';
import StatCard from './StatCard.vue';

axios.defaults.headers.common['X-CSRF-TOKEN'] = document.querySelector('meta[name="csrf-token"]')?.content || '';
axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';
axios.defaults.headers.common.Accept = 'application/json';

const props = defineProps({ connected: Boolean, statistics: Object, revenue: Array, targets: Object, settings: Object, filter: Object, endpoints: Object, capabilities: Object });
const state = reactive({ statistics: props.statistics || { series: [], summary: {} }, targets: props.targets || {}, connected: props.connected });
const filter = reactive({ mode: props.filter.displayMode, from: props.filter.from, to: props.filter.to, selectedMonth: props.filter.selectedMonth, period: 'monthly', year: props.statistics?.year || new Date().getFullYear(), month: props.statistics?.month || new Date().getMonth() + 1 });
const loading = ref(false);
const error = ref('');
const targetOpen = ref(false);
const targetSaving = ref(false);
const targetMessage = ref('');
const targetForm = reactive({ month: props.targets?.month || props.filter.selectedMonth, ralan: Number(props.targets?.ralan_target || 0), ranap: Number(props.targets?.ranap_target || 0), igd: Number(props.targets?.igd_target || 0) });
let refreshTimer;
const summary = computed(() => state.statistics.summary || {});
const trend = (current, previous) => previous > 0 ? Math.round((current - previous) / previous * 1000) / 10 : current > 0 ? 100 : 0;
const seriesValues = (key) => (state.statistics.series || []).map((row) => Number(row[key]) || 0);
const serviceReportUrl = (key) => {
    const base = props.endpoints.serviceReports?.[key];
    if (!base) return null;
    const params = new URLSearchParams({ from: filter.from, to: filter.to });
    return `${base}?${params}`;
};
const navigateToService = (seriesIndex) => {
    const key = ['ralan', 'ranap', 'igd'][seriesIndex];
    const href = serviceReportUrl(key);
    if (href) window.location.assign(href);
};
const cards = computed(() => [
    { title: 'Total Pasien Rawat Jalan', value: summary.value.ralan_selected || 0, change: trend(summary.value.ralan_selected || 0, summary.value.ralan_previous_selected || 0), key: 'ralan', tone: { color: '#0d9488' }, icon: UserGroupIcon, href: serviceReportUrl('ralan') },
    { title: 'Pasien Rawat Inap', value: summary.value.ranap_selected || 0, change: trend(summary.value.ranap_selected || 0, summary.value.ranap_previous_selected || 0), key: 'ranap', tone: { color: '#6366f1' }, icon: BuildingOffice2Icon, href: serviceReportUrl('ranap') },
    { title: 'Kunjungan IGD', value: summary.value.igd_selected || 0, change: trend(summary.value.igd_selected || 0, summary.value.igd_previous_selected || 0), key: 'igd', tone: { color: '#f43f5e' }, icon: ExclamationTriangleIcon, href: serviceReportUrl('igd') },
    ...((props.revenue || []).length ? [{ title: 'Total Pendapatan', value: props.revenue.reduce((sum, row) => sum + Number(row.total || 0), 0), change: 0, key: 'revenue', tone: { color: '#f59e0b' }, icon: BanknotesIcon }] : []),
]);
const chartSeries = computed(() => [{ name: 'Rawat Jalan', data: seriesValues('ralan') }, { name: 'Rawat Inap', data: seriesValues('ranap') }, { name: 'IGD', data: seriesValues('igd') }]);
const hasServiceChartData = computed(() => (state.statistics.series || []).length > 0 && chartSeries.value.some((item) => item.data.some((value) => Number(value) > 0)));
const revenueSeries = computed(() => [{ name: 'Pendapatan', data: (props.revenue || []).map((row) => Number(row.total || 0)) }]);
const chartOptions = computed(() => ({ chart: { toolbar: { show: false }, zoom: { enabled: false }, fontFamily: 'inherit', events: { dataPointSelection: (_event, _context, config) => navigateToService(config.seriesIndex), legendClick: (_context, seriesIndex) => { navigateToService(seriesIndex); return false; } } }, colors: ['#0d9488', '#6366f1', '#f43f5e'], stroke: { curve: 'smooth', width: 3 }, markers: { size: 5, hover: { size: 7 } }, dataLabels: { enabled: true, offsetY: -8, formatter: (value) => Number(value).toLocaleString('id-ID'), style: { fontSize: '10px', fontWeight: 700 }, background: { enabled: true, borderRadius: 4, padding: 4, opacity: .88, borderWidth: 0 } }, grid: { borderColor: '#e2e8f0', strokeDashArray: 4, padding: { top: 18 } }, xaxis: { categories: (state.statistics.series || []).map((row) => row.label), labels: { style: { colors: '#94a3b8', fontSize: '10px' } } }, yaxis: { min: 0, forceNiceScale: true, labels: { formatter: (value) => Math.round(value).toLocaleString('id-ID') } }, legend: { position: 'top', horizontalAlign: 'right', onItemClick: { toggleDataSeries: false } }, tooltip: { shared: true, followCursor: true, y: { formatter: (value, { seriesIndex }) => `${Number(value).toLocaleString('id-ID')} kunjungan · klik ke dashboard ${['Rawat Jalan', 'Rawat Inap', 'IGD'][seriesIndex]}` } } }));

const loadChart = async () => {
    loading.value = true;
    error.value = '';
    try {
        const { data } = await axios.get(props.endpoints.data, { params: { period: filter.period, year: filter.year, month: filter.month, from: filter.from, to: filter.to } });
        state.statistics = data;
        state.targets = data.targets || state.targets;
        state.connected = true;
    } catch (exception) {
        error.value = exception.response?.data?.message || 'Data dashboard tidak dapat dimuat.';
    } finally {
        loading.value = false;
    }
};

const applyDisplayFilter = () => {
    const params = new URLSearchParams({ display_mode: filter.mode });
    if (filter.mode === 'range') { params.set('from', filter.from); params.set('to', filter.to); }
    if (filter.mode === 'month') params.set('selected_month', filter.selectedMonth);
    window.location.assign(`${props.endpoints.dashboard}?${params}`);
};
const selectDisplayMode = (value) => {
    filter.mode = value;
    if (['today', 'months_3', 'months_6', 'months_9'].includes(value)) applyDisplayFilter();
};
const saveTargets = async () => {
    if (targetSaving.value) return;
    targetSaving.value = true;
    targetMessage.value = '';
    try {
        const { data } = await axios.put(props.endpoints.target, { target_month: targetForm.month, ralan_target: targetForm.ralan, ranap_target: targetForm.ranap, igd_target: targetForm.igd });
        state.targets = data.targets;
        targetMessage.value = data.message;
        window.setTimeout(() => { targetOpen.value = false; }, 700);
    } catch (exception) {
        targetMessage.value = exception.response?.data?.message || 'Target tidak dapat disimpan.';
    } finally { targetSaving.value = false; }
};

onMounted(() => {
    const interval = Math.max(60, Number(props.settings?.refresh_seconds || 600)) * 1000;
    refreshTimer = window.setInterval(() => {
        if (document.visibilityState === 'visible') loadChart();
    }, interval);
});
onBeforeUnmount(() => window.clearInterval(refreshTimer));
</script>

<template>
    <div class="space-y-6">
        <section class="overflow-hidden rounded-3xl bg-gradient-to-r from-teal-600 to-emerald-500 p-6 text-white shadow-xl md:p-8"><div class="max-w-3xl"><span class="rounded-full bg-white/15 px-3 py-1 text-[10px] font-bold uppercase tracking-wider">Dashboard Eksekutif</span><h1 class="mt-4 text-3xl font-bold tracking-tight md:text-4xl">Monitor Kinerja Rumah Sakit</h1><p class="mt-2 text-sm text-white/80">Pantau pelayanan, tren pasien, dan target operasional dalam satu tampilan.</p><div class="mt-5 inline-flex items-center gap-2 rounded-full bg-white/15 px-3 py-2 text-xs"><span class="h-2 w-2 rounded-full" :class="state.connected ? 'bg-lime-300' : 'bg-rose-300'"></span>{{ state.connected ? 'SIMRS terhubung' : 'Sumber SIMRS tidak tersedia' }}</div></div></section>

        <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"><div class="flex flex-col gap-4 xl:flex-row xl:items-end"><div class="min-w-52"><p class="text-[10px] font-bold uppercase tracking-wider text-teal-600">Periode Data</p><strong class="text-sm text-slate-800">Atur cakupan dashboard</strong></div><div class="flex flex-1 flex-wrap gap-2"><label v-for="option in [['today','Hari Ini'],['range','Rentang'],['month','Bulan'],['months_3','3 Bulan'],['months_6','6 Bulan'],['months_9','9 Bulan']]" :key="option[0]" class="cursor-pointer"><input :checked="filter.mode === option[0]" type="radio" class="peer sr-only" :value="option[0]" @change="selectDisplayMode(option[0])"><span class="block rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-500 peer-checked:border-teal-500 peer-checked:bg-teal-50 peer-checked:text-teal-700">{{ option[1] }}</span></label></div><div v-if="filter.mode === 'range'" class="flex gap-2"><input v-model="filter.from" type="date" class="rounded-xl border border-slate-200 px-3 py-2 text-xs"><input v-model="filter.to" type="date" class="rounded-xl border border-slate-200 px-3 py-2 text-xs"></div><input v-if="filter.mode === 'month'" v-model="filter.selectedMonth" type="month" class="rounded-xl border border-slate-200 px-3 py-2 text-xs"><button v-if="['range','month'].includes(filter.mode)" class="rounded-xl bg-teal-600 px-5 py-2.5 text-xs font-bold text-white shadow-md hover:bg-teal-700" @click="applyDisplayFilter">Terapkan</button></div></section>

        <div v-if="error" class="flex items-center justify-between rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-700"><span>{{ error }}</span><button class="inline-flex items-center gap-2 font-bold" @click="loadChart"><ArrowPathIcon class="h-4 w-4" />Coba Lagi</button></div>

        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4"><StatCard v-for="card in cards" :key="card.title" v-bind="card" :values="card.key === 'revenue' ? (revenue || []).map(row => Number(row.total || 0)) : seriesValues(card.key)" :loading="loading" /></section>

        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"><div class="flex flex-col gap-4 border-b border-slate-100 pb-4 xl:flex-row xl:items-end xl:justify-between"><div><p class="text-[10px] font-bold uppercase tracking-wider text-teal-600">Tren Pelayanan</p><h2 class="mt-1 text-xl font-bold text-slate-900">Statistik Pelayanan</h2><div v-if="capabilities.viewServiceReports" class="mt-3 flex flex-wrap gap-2"><a v-for="link in [['ralan','Rawat Jalan','#0d9488'],['ranap','Rawat Inap','#6366f1'],['igd','IGD','#f43f5e']]" :key="link[0]" :href="serviceReportUrl(link[0])" class="rounded-full border px-3 py-1.5 text-[10px] font-bold transition hover:-translate-y-0.5" :style="{ color: link[2], borderColor: `${link[2]}55`, backgroundColor: `${link[2]}0d` }">Buka {{ link[1] }} →</a></div></div><div class="flex flex-wrap gap-2"><select v-model="filter.period" class="rounded-xl border border-slate-200 px-3 py-2 text-xs"><option value="weekly">Mingguan</option><option value="monthly">Bulanan</option><option value="yearly">Tahunan</option></select><select v-model.number="filter.year" class="rounded-xl border border-slate-200 px-3 py-2 text-xs"><option v-for="year in 6" :key="year" :value="new Date().getFullYear() - 5 + year">{{ new Date().getFullYear() - 5 + year }}</option></select><select v-model.number="filter.month" class="rounded-xl border border-slate-200 px-3 py-2 text-xs"><option v-for="month in 12" :key="month" :value="month">Bulan {{ month }}</option></select><button class="inline-flex items-center gap-2 rounded-xl bg-slate-900 px-4 py-2 text-xs font-bold text-white disabled:opacity-50" :disabled="loading" @click="loadChart"><ArrowPathIcon class="h-4 w-4" :class="loading ? 'animate-spin' : ''" />Perbarui</button></div></div><div v-if="loading" class="mt-5 h-80 animate-pulse rounded-xl bg-slate-100"></div><VueApexCharts v-else-if="hasServiceChartData" class="mt-5 cursor-pointer" type="line" height="360" :options="chartOptions" :series="chartSeries" /><div v-else class="mt-5 grid h-72 place-items-center rounded-xl border border-dashed border-slate-200 bg-slate-50 text-center text-sm text-slate-400">Belum ada data pelayanan untuk periode yang dipilih.</div></section>

        <section v-if="revenue?.length" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"><div><p class="text-[10px] font-bold uppercase tracking-wider text-amber-600">Pendapatan</p><h2 class="mt-1 text-xl font-bold text-slate-900">Tren Pendapatan</h2></div><VueApexCharts class="mt-5" type="bar" height="300" :options="{ ...chartOptions, colors: ['#f59e0b'], xaxis: { categories: revenue.map(row => row.tanggal) }, yaxis: { labels: { formatter: value => `Rp ${Math.round(value).toLocaleString('id-ID')}` } } }" :series="revenueSeries" /></section>

        <section><div class="mb-3 flex items-center justify-between"><h2 class="text-xl font-bold text-slate-900">Target Bulanan</h2><button v-if="capabilities.manageTargets" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 text-xs font-bold text-slate-600" @click="targetOpen = true"><Cog6ToothIcon class="h-4 w-4" />Atur Target</button></div><div class="grid gap-4 md:grid-cols-3"><article v-for="target in [['Rawat Jalan','ralan'],['Rawat Inap','ranap'],['IGD','igd']]" :key="target[1]" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"><p class="text-xs font-bold text-slate-500">Target {{ target[0] }}</p><div class="mt-3 flex items-end justify-between"><strong class="text-3xl text-slate-900">{{ Number(summary[`${target[1]}_month`] || 0).toLocaleString('id-ID') }}</strong><span class="text-xs text-slate-400">/ {{ Number(state.targets[`${target[1]}_target`] || 0).toLocaleString('id-ID') }}</span></div><div class="mt-4 h-2 overflow-hidden rounded-full bg-slate-100"><span class="block h-full rounded-full bg-teal-500" :style="{ width: `${Math.min(100, (summary[`${target[1]}_month`] || 0) / Math.max(1, state.targets[`${target[1]}_target`] || 0) * 100)}%` }"></span></div></article></div></section>

        <div v-if="targetOpen" class="fixed inset-0 z-[100] grid place-items-center bg-slate-950/45 p-4 backdrop-blur-sm" @click.self="targetOpen = false"><form class="w-full max-w-lg rounded-2xl bg-white p-6 shadow-2xl" @submit.prevent="saveTargets"><div class="flex items-start justify-between"><div><p class="text-[10px] font-bold uppercase tracking-wider text-teal-600">Administrasi</p><h2 class="mt-1 text-xl font-bold text-slate-900">Atur Target Pelayanan</h2></div><button type="button" class="grid h-9 w-9 place-items-center rounded-lg bg-slate-100" @click="targetOpen = false"><XMarkIcon class="h-5 w-5" /></button></div><div class="mt-5 grid gap-4"><label class="grid gap-1 text-xs font-bold text-slate-600">Bulan<input v-model="targetForm.month" type="month" class="h-11 rounded-xl border border-slate-200 px-3"></label><label v-for="item in [['ralan','Rawat Jalan'],['ranap','Rawat Inap'],['igd','IGD']]" :key="item[0]" class="grid gap-1 text-xs font-bold text-slate-600">Target {{ item[1] }}<input v-model.number="targetForm[item[0]]" type="number" min="0" class="h-11 rounded-xl border border-slate-200 px-3"></label></div><p class="mt-3 min-h-5 text-xs text-teal-600">{{ targetMessage }}</p><button class="mt-2 w-full rounded-xl bg-teal-600 px-4 py-3 text-sm font-bold text-white disabled:opacity-50" :disabled="targetSaving">{{ targetSaving ? 'Menyimpan...' : 'Simpan Target' }}</button></form></div>
    </div>
</template>
