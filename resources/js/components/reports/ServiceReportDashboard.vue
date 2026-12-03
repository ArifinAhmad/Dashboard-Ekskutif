<script setup>
import VueApexCharts from 'vue3-apexcharts';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { ArrowDownTrayIcon, ArrowPathIcon, CalendarDaysIcon, ChartBarIcon, ChevronLeftIcon, ChevronRightIcon, ExclamationTriangleIcon, XMarkIcon } from '@heroicons/vue/24/outline';
import { ArrowDownRightIcon, ArrowUpRightIcon } from '@heroicons/vue/24/solid';

const props = defineProps({ module: String, report: String, title: String, connected: Boolean, from: String, to: String, summary: Object, sections: Array, routes: Object });
const period = ref('all');
const currentPage = ref(1);
const pageSize = ref(window.matchMedia('(max-width: 768px)').matches ? 3 : 6);
const detail = ref(null);
const fromDate = ref(props.from);
const toDate = ref(props.to);
const loading = ref(false);
const moduleTone = computed(() => props.report === 'rawat-inap' ? { main: '#6366f1', soft: 'from-indigo-600 to-violet-500', label: 'Rawat Inap' } : props.report === 'igd' ? { main: '#f43f5e', soft: 'from-rose-600 to-orange-500', label: 'Gawat Darurat' } : { main: '#0d9488', soft: 'from-teal-600 to-emerald-500', label: 'Rawat Jalan' });
const chartableSections = computed(() => (props.sections || []).filter((section) => {
    const categories = Array.isArray(section.categories) ? section.categories : [];
    const series = Array.isArray(section.series) ? section.series : [];
    return categories.length > 0 && series.some((item) => Array.isArray(item.data) && item.data.length > 0);
}));
const filteredSections = computed(() => chartableSections.value.filter((section) => period.value === 'all' || section.periodGroup === period.value));
const totalPages = computed(() => Math.max(1, Math.ceil(filteredSections.value.length / pageSize.value)));
const visibleSections = computed(() => filteredSections.value.slice((currentPage.value - 1) * pageSize.value, currentPage.value * pageSize.value));
const summaryCards = computed(() => Object.entries(props.summary || {}).slice(0, 6));
const formatValue = (value, format = 'number') => format === 'currency' ? `Rp ${Number(value).toLocaleString('id-ID')}` : Number(value).toLocaleString('id-ID');
const normalizedCategories = (section) => Array.isArray(section.categories) ? section.categories.map((value) => String(value || '-')) : [];
const normalizedSeries = (section) => Array.isArray(section.series) ? section.series.map((series) => ({
    name: String(series.name || 'Jumlah'),
    data: Array.isArray(series.data) ? series.data.map((value) => Number.isFinite(Number(value)) ? Number(value) : 0) : [],
})) : [];
const hasChartData = (section) => normalizedCategories(section).length > 0 && normalizedSeries(section).some((series) => series.data.length > 0);
const safeChartType = (section) => section.chartType === 'donut' && normalizedSeries(section).length !== 1 ? 'bar' : section.chartType;
const chartHeight = (section) => safeChartType(section) === 'bar'
    ? Math.min(1200, Math.max(320, normalizedCategories(section).length * 46))
    : 340;
const chartOptions = (section) => ({
    chart: { toolbar: { show: false }, zoom: { enabled: false }, fontFamily: 'inherit', foreColor: '#64748b' },
    colors: [section.color, '#6366f1', '#f59e0b', '#f43f5e'],
    stroke: { curve: 'smooth', width: 3 },
    fill: section.chartType === 'area' ? { type: 'gradient', gradient: { opacityFrom: .34, opacityTo: .04, stops: [0, 90, 100] } } : undefined,
    markers: { size: section.chartType === 'area' || section.chartType === 'line' ? 4 : 0 },
    dataLabels: { enabled: false },
    plotOptions: { bar: { horizontal: section.chartType === 'bar', borderRadius: 5, barHeight: '65%' }, pie: { donut: { size: '62%' } } },
    labels: normalizedCategories(section),
    xaxis: safeChartType(section) === 'donut' ? undefined : { categories: normalizedCategories(section), labels: { rotate: -35, hideOverlappingLabels: true, trim: true, style: { colors: '#94a3b8', fontSize: '10px' } } },
    yaxis: safeChartType(section) === 'donut' ? undefined : { min: 0, labels: { formatter: (value) => formatValue(Math.round(value), section.format) } },
    grid: { borderColor: '#e2e8f0', strokeDashArray: 4 },
    legend: { position: 'top', horizontalAlign: 'right', fontSize: '10px' },
    tooltip: { shared: safeChartType(section) !== 'donut', intersect: safeChartType(section) === 'donut', y: { formatter: (value) => formatValue(value, section.format) } },
});
const chartSeries = (section) => safeChartType(section) === 'donut' ? normalizedSeries(section)[0]?.data || [] : normalizedSeries(section);
const applyDates = (refresh = false) => {
    loading.value = true;
    const params = new URLSearchParams({ from: fromDate.value, to: toDate.value });
    if (refresh) params.set('refresh', '1');
    window.location.assign(`${props.routes.show}?${params}`);
};
const setPeriod = (value) => { period.value = value; currentPage.value = 1; };
const resize = () => { const next = window.matchMedia('(max-width: 768px)').matches ? 3 : 6; if (next !== pageSize.value) { pageSize.value = next; currentPage.value = 1; } };
onMounted(() => window.addEventListener('resize', resize));
onBeforeUnmount(() => window.removeEventListener('resize', resize));
</script>

<template>
    <div class="space-y-6">
        <section class="relative overflow-hidden rounded-3xl bg-gradient-to-r p-7 text-white shadow-xl" :class="moduleTone.soft"><div class="relative z-10 max-w-3xl"><span class="rounded-full bg-white/15 px-3 py-1 text-[10px] font-black uppercase tracking-[.16em]">Pelayanan Rumah Sakit</span><h1 class="mt-4 text-3xl font-bold tracking-tight md:text-4xl">Dashboard {{ moduleTone.label }}</h1><p class="mt-2 text-sm text-white/80">Visualisasi lengkap periode {{ from }} sampai {{ to }}.</p><span class="mt-5 inline-flex items-center gap-2 rounded-full bg-white/15 px-3 py-2 text-xs"><i class="h-2 w-2 rounded-full" :class="connected ? 'bg-lime-300' : 'bg-rose-200'"></i>{{ connected ? 'SIMRS terhubung' : 'SIMRS tidak terhubung' }}</span></div><div class="absolute -bottom-24 -right-12 h-64 w-64 rounded-full border border-white/15"></div></section>

        <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"><div class="flex flex-col gap-4 lg:flex-row lg:items-end"><div class="min-w-48"><p class="text-[10px] font-black uppercase tracking-wider" :style="{ color: moduleTone.main }">Filter Periode</p><strong class="text-sm text-slate-800">Rentang data pelayanan</strong></div><label class="grid flex-1 gap-1 text-[10px] font-bold text-slate-500">Dari<input v-model="fromDate" type="date" class="h-11 rounded-xl border border-slate-200 px-3 text-xs"></label><label class="grid flex-1 gap-1 text-[10px] font-bold text-slate-500">Sampai<input v-model="toDate" type="date" class="h-11 rounded-xl border border-slate-200 px-3 text-xs"></label><button class="inline-flex h-11 items-center justify-center gap-2 rounded-xl px-5 text-xs font-bold text-white" :style="{ background: moduleTone.main }" @click="applyDates(false)"><CalendarDaysIcon class="h-4 w-4" />Tampilkan</button><button class="inline-flex h-11 items-center justify-center gap-2 rounded-xl bg-slate-900 px-4 text-xs font-bold text-white" @click="applyDates(true)"><ArrowPathIcon class="h-4 w-4" />Perbarui</button><a v-if="routes.excel" :href="`${routes.excel}?from=${fromDate}&to=${toDate}`" class="inline-flex h-11 items-center justify-center gap-2 rounded-xl border border-slate-200 px-4 text-xs font-bold text-slate-600"><ArrowDownTrayIcon class="h-4 w-4" />Excel</a></div></section>

        <div v-if="!connected" class="rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-700"><ExclamationTriangleIcon class="mr-2 inline h-5 w-5" />Koneksi SIMRS belum tersedia. Data grafik tidak dapat dimuat.</div>
        <template v-else>
            <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3"><article v-for="([label, value], index) in summaryCards" :key="label" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"><div class="flex items-start justify-between"><span class="grid h-11 w-11 place-items-center rounded-xl text-white" :style="{ background: sections[index]?.color || moduleTone.main }"><ChartBarIcon class="h-5 w-5" /></span><small class="rounded-full bg-slate-100 px-2 py-1 text-[9px] font-bold text-slate-500">{{ from }} — {{ to }}</small></div><p class="mt-4 text-[10px] font-bold uppercase tracking-wide text-slate-400">{{ label }}</p><strong class="mt-1 block text-3xl text-slate-900">{{ Number(value).toLocaleString('id-ID') }}</strong></article></section>

            <section class="flex flex-col gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between"><div><p class="text-[10px] font-black uppercase tracking-wider" :style="{ color: moduleTone.main }">Visualisasi Data</p><strong class="text-sm text-slate-800">{{ filteredSections.length }} grafik tersedia</strong></div><div class="flex rounded-xl bg-slate-100 p-1"><button v-for="option in [['all','Semua'],['daily','Harian'],['monthly','Bulanan']]" :key="option[0]" class="rounded-lg px-4 py-2 text-xs font-bold" :class="period === option[0] ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500'" @click="setPeriod(option[0])">{{ option[1] }}</button></div></section>

            <section v-if="loading" class="grid gap-4 lg:grid-cols-2"><div v-for="item in 6" :key="item" class="h-96 animate-pulse rounded-2xl bg-slate-100"></div></section>
            <section v-else-if="visibleSections.length" class="grid gap-4 lg:grid-cols-2"><article v-for="section in visibleSections" :key="section.id" class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm transition hover:-translate-y-0.5 hover:shadow-lg"><button class="flex w-full items-start justify-between gap-3 border-b border-slate-100 p-5 text-left" @click="detail = section"><div><span class="text-[9px] font-black uppercase tracking-wider" :style="{ color: section.color }">{{ safeChartType(section) }}</span><h2 class="mt-1 text-lg font-bold text-slate-900">{{ section.title }}</h2><p class="mt-1 text-[10px] text-slate-400">{{ normalizedCategories(section).length }} kategori · klik untuk detail</p></div><span class="rounded-full px-2 py-1 text-[10px] font-bold" :class="section.delta === null ? 'bg-slate-100 text-slate-500' : section.delta >= 0 ? 'bg-emerald-50 text-emerald-600' : 'bg-rose-50 text-rose-600'"><ArrowUpRightIcon v-if="section.delta !== null && section.delta >= 0" class="mr-1 inline h-3 w-3" /><ArrowDownRightIcon v-if="section.delta !== null && section.delta < 0" class="mr-1 inline h-3 w-3" />{{ section.delta === null ? '-' : `${Math.abs(section.delta)}%` }}</span></button><div v-if="hasChartData(section)" class="max-h-[1220px] overflow-auto"><VueApexCharts :type="safeChartType(section)" :height="chartHeight(section)" :options="chartOptions(section)" :series="chartSeries(section)" /></div><div v-else class="grid h-72 place-items-center bg-slate-50 px-6 text-center text-xs text-slate-400">Data section tersedia, tetapi belum memiliki seri numerik untuk divisualisasikan.</div></article></section>
            <div v-else class="grid min-h-72 place-items-center rounded-2xl border border-dashed border-slate-300 bg-white text-sm text-slate-400">Tidak ada data pada periode ini.</div>

            <nav v-if="totalPages > 1" class="flex items-center justify-center gap-2"><button class="grid h-10 w-10 place-items-center rounded-xl border border-slate-200 bg-white disabled:opacity-30" :disabled="currentPage === 1" @click="currentPage--"><ChevronLeftIcon class="h-4 w-4" /></button><button v-for="page in totalPages" :key="page" class="h-10 min-w-10 rounded-xl px-3 text-xs font-bold" :class="page === currentPage ? 'text-white' : 'border border-slate-200 bg-white text-slate-500'" :style="page === currentPage ? { background: moduleTone.main } : {}" @click="currentPage = page">{{ page }}</button><button class="grid h-10 w-10 place-items-center rounded-xl border border-slate-200 bg-white disabled:opacity-30" :disabled="currentPage === totalPages" @click="currentPage++"><ChevronRightIcon class="h-4 w-4" /></button></nav>
        </template>

        <div v-if="detail" class="fixed inset-0 z-[100] grid place-items-center bg-slate-950/45 p-4 backdrop-blur-sm" @click.self="detail = null"><section class="max-h-[90vh] w-full max-w-5xl overflow-hidden rounded-2xl bg-white shadow-2xl"><header class="flex items-start justify-between border-b border-slate-100 p-5"><div><p class="text-[9px] font-black uppercase tracking-wider" :style="{ color: detail.color }">Detail Visualisasi</p><h2 class="mt-1 text-xl font-bold text-slate-900">{{ detail.title }}</h2></div><button class="grid h-9 w-9 place-items-center rounded-lg bg-slate-100" @click="detail = null"><XMarkIcon class="h-5 w-5" /></button></header><div class="max-h-[72vh] overflow-auto p-5"><div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3"><article v-for="row in detail.rows" :key="row.label" class="rounded-xl border border-slate-200 bg-slate-50 p-4"><strong class="block truncate text-xs text-slate-800">{{ row.label }}</strong><div class="mt-3 flex flex-wrap gap-4"><span v-for="value in row.values" :key="value.label"><small class="block text-[9px] text-slate-400">{{ value.label }}</small><b class="text-base text-slate-900">{{ formatValue(value.value, value.format) }}</b></span></div></article></div></div></section></div>
    </div>
</template>
