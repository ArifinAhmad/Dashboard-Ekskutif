<script setup>
import { computed, defineAsyncComponent, ref, watch } from 'vue';
import { ArrowDownTrayIcon, ArrowPathIcon, BarsArrowDownIcon, BarsArrowUpIcon, CalendarDaysIcon, ChartBarIcon, ExclamationTriangleIcon, EyeIcon, XMarkIcon } from '@heroicons/vue/24/outline';
import MjknSummaryPanel from '../shared/MjknSummaryPanel.vue';
import LoadingAlertBanner from '../shared/LoadingAlertBanner.vue';

const VueApexCharts = defineAsyncComponent(() => import('vue3-apexcharts'));
const PatientGeographyMap = defineAsyncComponent(() => import('./PatientGeographyMap.vue'));

const props = defineProps({
    module: String,
    report: String,
    title: String,
    connected: Boolean,
    from: String,
    to: String,
    summary: Object,
    mjkn: { type: Object, default: null },
    sections: Array,
    cache: { type: Object, default: () => ({ store: 'file', hit: false, stale: false }) },
    routes: Object,
});

const period = ref('all');
const selectedSection = ref(0);
const detail = ref(null);
const fromState = ref(props.from);
const toState = ref(props.to);
const connectedState = ref(Boolean(props.connected));
const summaryState = ref(props.summary || {});
const mjknState = ref(props.mjkn || null);
const sectionsState = ref(props.sections || []);
const cacheMeta = ref(props.cache || { store: 'file', hit: false, stale: false });
const routesState = ref(props.routes || {});
const fromDate = ref(props.from);
const toDate = ref(props.to);
const loading = ref(false);
const errorMessage = ref('');
const topTab = ref('disease');
const sortDirection = ref('desc');
const topSortDirection = ref('desc');
let activeController = null;

const moduleTone = computed(() => props.report === 'rawat-inap' ? { main: '#6366f1', soft: 'from-indigo-600 to-violet-500', label: 'Rawat Inap' } : props.report === 'igd' ? { main: '#f43f5e', soft: 'from-rose-600 to-orange-500', label: 'Gawat Darurat' } : { main: '#0d9488', soft: 'from-teal-600 to-emerald-500', label: 'Rawat Jalan' });

const cacheLabel = computed(() => {
    const store = String(cacheMeta.value?.store || 'cache').toLowerCase();
    const engine = store === 'redis' ? 'Redis' : 'Cache Lokal';
    if (cacheMeta.value?.stale) return `${engine} · Refresh Latar`;
    if (cacheMeta.value?.hit) return `${engine} · Instan`;
    return `${engine} · Tersimpan`;
});

const topSections = computed(() => props.report === 'rawat-jalan' ? {
    disease: (sectionsState.value || []).find((section) => section.title.includes('Penyakit Terbanyak')),
    procedure: (sectionsState.value || []).find((section) => section.title.includes('Prosedur ICD-9')),
    billing: (sectionsState.value || []).find((section) => section.title.includes('Tindakan Billing')),
} : {});
const topSectionIds = computed(() => new Set(Object.values(topSections.value).filter(Boolean).map((section) => section.id)));
const activeTopSection = computed(() => topSections.value[topTab.value] || null);
const activeTopRows = computed(() => {
    const list = [...(activeTopSection.value?.rows || [])];
    const dir = topSortDirection.value === 'asc' ? 1 : -1;
    return list.sort((a, b) => (Number(a.values?.[0]?.value || 0) - Number(b.values?.[0]?.value || 0)) * dir || String(a.label || '').localeCompare(String(b.label || ''), 'id'));
});
const topMaximum = computed(() => Math.max(1, ...activeTopRows.value.map((row) => Number(row.values?.[0]?.value || 0))));
const chartableSections = computed(() => (sectionsState.value || []).filter((section) => {
    const categories = Array.isArray(section.categories) ? section.categories : [];
    const series = Array.isArray(section.series) ? section.series : [];
    return !topSectionIds.value.has(section.id) && categories.length > 0 && series.some((item) => Array.isArray(item.data) && item.data.length > 0);
}));
const filteredSections = computed(() => chartableSections.value.filter((section) => period.value === 'all' || section.periodGroup === period.value));
const activeSection = computed(() => filteredSections.value[selectedSection.value] || null);
const isChronologicalSection = (section) => ['daily', 'weekly', 'monthly'].includes(section?.periodGroup);
const rowPrimaryValue = (row) => Math.max(0, ...(row?.values || []).map((value) => Number(value.value || 0)));
const sortedSectionOrder = (section, direction) => {
    const rows = Array.isArray(section?.rows) ? section.rows : [];
    const indices = rows.map((_row, index) => index);
    if (!section || isChronologicalSection(section)) return indices;
    const dir = direction === 'asc' ? 1 : -1;
    return indices.sort((a, b) => {
        const diff = (rowPrimaryValue(rows[a]) - rowPrimaryValue(rows[b])) * dir;
        return diff !== 0 ? diff : String(rows[a]?.label || '').localeCompare(String(rows[b]?.label || ''), 'id');
    });
};
const activeOrder = computed(() => sortedSectionOrder(activeSection.value, sortDirection.value));
const activeRows = computed(() => {
    const rows = activeSection.value?.rows || [];
    return activeOrder.value.map((index) => rows[index]).filter(Boolean);
});
const activeMaximum = computed(() => Math.max(1, ...activeRows.value.map((row) => Math.max(...(row.values || []).map((value) => Number(value.value || 0))))));
const isGeographySection = (section) => Boolean(section?.title?.includes('Geografis Pasien'));
const isGeography = computed(() => isGeographySection(activeSection.value));
const selectedGeography = ref('');
const toggleGeography = (label) => {
    selectedGeography.value = selectedGeography.value === label ? '' : label;
};
const summaryCards = computed(() => Object.entries(summaryState.value || {}).slice(0, 6));
const formatValue = (value, format = 'number') => format === 'currency' ? `Rp ${Number(value).toLocaleString('id-ID')}` : Number(value).toLocaleString('id-ID');
const normalizedCategories = (section) => {
    const raw = Array.isArray(section.categories) ? section.categories.map((value) => String(value ?? '-')) : [];
    const order = section === activeSection.value ? activeOrder.value : sortedSectionOrder(section, sortDirection.value);
    return order.length === raw.length ? order.map((index) => raw[index]) : raw;
};
const normalizedSeries = (section) => {
    const order = section === activeSection.value ? activeOrder.value : sortedSectionOrder(section, sortDirection.value);
    return Array.isArray(section.series) ? section.series.map((series) => {
        const rawData = Array.isArray(series.data) ? series.data.map((value) => Number.isFinite(Number(value)) ? Number(value) : 0) : [];
        return {
            name: String(series.name || 'Jumlah'),
            data: order.length === rawData.length ? order.map((index) => rawData[index]) : rawData,
        };
    }) : [];
};
const hasChartData = (section) => normalizedCategories(section).length > 0 && normalizedSeries(section).some((series) => series.data.length > 0);
const safeChartType = () => 'area';
const chartHeight = () => 380;
const chartOptions = (section) => ({
    chart: { toolbar: { show: false }, zoom: { enabled: false }, fontFamily: 'inherit', foreColor: '#64748b', animations: { enabled: false } },
    colors: [section.color, '#6366f1', '#f59e0b', '#f43f5e'],
    stroke: { curve: 'smooth', width: 3 },
    fill: { type: 'gradient', gradient: { opacityFrom: .38, opacityTo: .06, stops: [0, 88, 100] } },
    markers: { size: 4, hover: { size: 6 } },
    dataLabels: { enabled: false },
    plotOptions: { bar: { horizontal: false, borderRadius: 5 }, pie: { donut: { size: '62%' } } },
    labels: normalizedCategories(section),
    xaxis: { categories: normalizedCategories(section), tickPlacement: 'on', labels: { rotate: -35, hideOverlappingLabels: true, trim: true, style: { colors: '#94a3b8', fontSize: '10px' } } },
    yaxis: { min: 0, forceNiceScale: true, labels: { formatter: (value) => formatValue(Math.round(value), section.format) } },
    grid: { borderColor: '#e2e8f0', strokeDashArray: 4 },
    legend: { position: 'top', horizontalAlign: 'right', fontSize: '10px' },
    tooltip: { shared: true, intersect: false, y: { formatter: (value) => formatValue(value, section.format) } },
});
const chartSeries = (section) => normalizedSeries(section);

const localDate = (date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
const presetDates = (preset) => {
    const end = new Date();
    const endStr = localDate(end);
    if (preset === 'today') return [endStr, endStr];
    if (preset === 'week') {
        const start = new Date(end.getFullYear(), end.getMonth(), end.getDate() - 6);
        return [localDate(start), endStr];
    }
    if (preset === 'month') {
        const start = new Date(end.getFullYear(), end.getMonth(), 1);
        return [localDate(start), endStr];
    }
    const months = Number(preset);
    const start = new Date(end.getFullYear(), end.getMonth() - months + 1, 1);
    return [localDate(start), endStr];
};
const isPresetActive = (preset) => {
    const [start, end] = presetDates(preset);
    return fromDate.value === start && toDate.value === end;
};

const applyDates = async (refresh = false) => {
    const params = new URLSearchParams({ from: fromDate.value, to: toDate.value });
    if (refresh) params.set('refresh', '1');
    const baseUrl = routesState.value?.show || props.routes?.show;
    const requestUrl = `${baseUrl}?${params}`;

    if (activeController) {
        activeController.abort();
    }
    activeController = new AbortController();
    loading.value = true;
    errorMessage.value = '';

    try {
        const response = await fetch(requestUrl, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            signal: activeController.signal,
        });
        if (!response.ok) {
            throw new Error(`Gagal memuat data (${response.status})`);
        }
        const data = await response.json();
        fromState.value = data.from || fromDate.value;
        toState.value = data.to || toDate.value;
        fromDate.value = fromState.value;
        toDate.value = toState.value;
        connectedState.value = Boolean(data.connected ?? true);
        summaryState.value = data.summary || {};
        mjknState.value = data.mjkn || null;
        sectionsState.value = data.sections || [];
        cacheMeta.value = data.cache || { store: 'file', hit: false, stale: false };
        if (data.routes) routesState.value = data.routes;
        detail.value = null;
        selectedGeography.value = '';
        if (selectedSection.value >= filteredSections.value.length) {
            selectedSection.value = 0;
        }

        const cleanParams = new URLSearchParams({ from: fromState.value, to: toState.value });
        window.history.replaceState({}, '', `${baseUrl}?${cleanParams}`);
    } catch (error) {
        if (error?.name === 'AbortError') return;
        errorMessage.value = error?.message || 'Gagal memuat data pelayanan.';
    } finally {
        loading.value = false;
    }
};

const applyDayPreset = (days) => {
    const [start, end] = presetDates(days === 1 ? 'today' : 'week');
    fromDate.value = start;
    toDate.value = end;
    applyDates(false);
};
const applyCurrentMonthPreset = () => {
    const [start, end] = presetDates('month');
    fromDate.value = start;
    toDate.value = end;
    applyDates(false);
};
const applyMonthPreset = (months) => {
    const [start, end] = presetDates(months);
    fromDate.value = start;
    toDate.value = end;
    applyDates(false);
};
const setPeriod = (value) => { period.value = value; selectedSection.value = 0; selectedGeography.value = ''; };
watch(filteredSections, () => { if (selectedSection.value >= filteredSections.value.length) selectedSection.value = 0; selectedGeography.value = ''; });
watch(selectedSection, () => { selectedGeography.value = ''; });
</script>

<template>
    <div class="space-y-6">
        <section class="relative overflow-hidden rounded-3xl bg-gradient-to-r p-7 text-white shadow-xl" :class="moduleTone.soft"><div class="relative z-10 max-w-3xl"><span class="rounded-full bg-white/15 px-3 py-1 text-[10px] font-black uppercase tracking-[.16em]">Pelayanan Rumah Sakit</span><h1 class="mt-4 text-3xl font-bold tracking-tight md:text-4xl">Dashboard {{ moduleTone.label }}</h1><p class="mt-2 text-sm text-white/80">Visualisasi lengkap periode {{ fromState }} sampai {{ toState }}.</p><span class="mt-5 inline-flex items-center gap-2 rounded-full bg-white/15 px-3 py-2 text-xs"><i class="h-2 w-2 rounded-full" :class="connectedState ? 'bg-lime-300' : 'bg-rose-200'"></i>{{ connectedState ? 'SIMRS terhubung' : 'SIMRS tidak tersedia' }}</span></div><div class="absolute -bottom-24 -right-12 h-64 w-64 rounded-full border border-white/15"></div></section>

        <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="rounded-xl border px-3.5 py-2 text-xs font-bold transition disabled:opacity-50" :class="isPresetActive('today') ? 'border-teal-600 bg-teal-600 text-white shadow-xs' : 'border-slate-200 bg-slate-50 text-slate-600 hover:border-teal-400 hover:bg-teal-50 hover:text-teal-700'" :disabled="loading" @click="applyDayPreset(1)">Hari Ini</button>
                    <button type="button" class="rounded-xl border px-3.5 py-2 text-xs font-bold transition disabled:opacity-50" :class="isPresetActive('week') ? 'border-teal-600 bg-teal-600 text-white shadow-xs' : 'border-slate-200 bg-slate-50 text-slate-600 hover:border-teal-400 hover:bg-teal-50 hover:text-teal-700'" :disabled="loading" @click="applyDayPreset(7)">Mingguan (7 Hari)</button>
                    <button type="button" class="rounded-xl border px-3.5 py-2 text-xs font-bold transition disabled:opacity-50" :class="isPresetActive('month') ? 'border-teal-600 bg-teal-600 text-white shadow-xs' : 'border-slate-200 bg-slate-50 text-slate-600 hover:border-teal-400 hover:bg-teal-50 hover:text-teal-700'" :disabled="loading" @click="applyCurrentMonthPreset">Bulan Ini (Minggu 1-4)</button>
                    <button v-for="months in [3,6,9]" :key="months" type="button" class="rounded-xl border px-3.5 py-2 text-xs font-bold transition disabled:opacity-50" :class="isPresetActive(months) ? 'border-teal-600 bg-teal-600 text-white shadow-xs' : 'border-slate-200 bg-slate-50 text-slate-600 hover:border-teal-400 hover:bg-teal-50 hover:text-teal-700'" :disabled="loading" @click="applyMonthPreset(months)">{{ months }} Bulan</button>
                </div>
                <span class="rounded-xl border border-emerald-200/80 bg-emerald-50 px-3 py-1.5 text-[11px] font-bold text-emerald-700">{{ cacheLabel }}</span>
            </div>
            <div class="flex flex-col gap-4 lg:flex-row lg:items-end">
                <div class="min-w-48"><p class="text-[10px] font-black uppercase tracking-wider" :style="{ color: moduleTone.main }">Filter Periode</p><strong class="text-sm text-slate-800">Rentang data pelayanan</strong></div>
                <label class="grid flex-1 gap-1 text-[10px] font-bold text-slate-500">Dari<input v-model="fromDate" type="date" class="h-11 rounded-xl border border-slate-200 px-3 text-xs"></label>
                <label class="grid flex-1 gap-1 text-[10px] font-bold text-slate-500">Sampai<input v-model="toDate" type="date" class="h-11 rounded-xl border border-slate-200 px-3 text-xs"></label>
                <button class="inline-flex h-11 items-center justify-center gap-2 rounded-xl px-5 text-xs font-bold text-white disabled:opacity-60" :disabled="loading" :style="{ background: moduleTone.main }" @click="applyDates(false)"><CalendarDaysIcon class="h-4 w-4" />{{ loading ? 'Memuat...' : 'Tampilkan' }}</button>
                <button class="inline-flex h-11 items-center justify-center gap-2 rounded-xl bg-slate-900 px-4 text-xs font-bold text-white disabled:opacity-60" :disabled="loading" @click="applyDates(true)"><ArrowPathIcon class="h-4 w-4" :class="loading ? 'animate-spin' : ''" />Perbarui</button>
                <a v-if="routesState.excel" :href="`${routesState.excel}?from=${fromDate}&to=${toDate}`" class="inline-flex h-11 items-center justify-center gap-2 rounded-xl border border-slate-200 px-4 text-xs font-bold text-slate-600"><ArrowDownTrayIcon class="h-4 w-4" />Excel</a>
            </div>
            <p v-if="errorMessage" class="mt-3 rounded-xl bg-rose-50 px-3.5 py-2 text-xs font-semibold text-rose-700">{{ errorMessage }}</p>
        </section>

        <LoadingAlertBanner
            :visible="loading"
            :title="`Memuat Data ${moduleTone.label}`"
            :message="`Sedang mengambil data pelayanan periode ${fromDate} s/d ${toDate}...`"
            tone="teal"
        />

        <div v-if="!connectedState" class="rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-700"><ExclamationTriangleIcon class="mr-2 inline h-5 w-5" />Koneksi SIMRS belum tersedia. Data grafik tidak dapat dimuat.</div>
        <template v-else>
            <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3"><article v-for="([label, value], index) in summaryCards" :key="label" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"><div class="flex items-start justify-between"><span class="grid h-11 w-11 place-items-center rounded-xl text-white" :style="{ background: sectionsState[index]?.color || moduleTone.main }"><ChartBarIcon class="h-5 w-5" /></span><small class="rounded-full bg-slate-100 px-2 py-1 text-[9px] font-bold text-slate-500">{{ fromState }} — {{ toState }}</small></div><p class="mt-4 text-[10px] font-bold uppercase tracking-wide text-slate-400">{{ label }}</p><strong class="mt-1 block text-3xl text-slate-900">{{ Number(value).toLocaleString('id-ID') }}</strong></article></section>

            <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"><div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"><div><p class="text-[10px] font-black uppercase tracking-wider" :style="{ color: moduleTone.main }">Visualisasi Data</p><strong class="text-sm text-slate-800">Pilih tab untuk melihat rincian</strong></div><div class="flex flex-wrap rounded-xl bg-slate-100 p-1"><button v-for="option in [['all','Semua'],['daily','Harian'],['weekly','Mingguan'],['monthly','Bulanan']]" :key="option[0]" class="rounded-lg px-4 py-2 text-xs font-bold" :class="period === option[0] ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500'" @click="setPeriod(option[0])">{{ option[1] }}</button></div></div><div class="mt-4 flex flex-wrap gap-2"><button v-for="(section, index) in filteredSections" :key="section.id" class="rounded-xl px-4 py-2 text-xs font-bold transition" :class="selectedSection === index ? 'text-white shadow' : 'border border-slate-200 bg-slate-50 text-slate-500'" :style="selectedSection === index ? { background: section.color } : {}" @click="selectedSection = index">{{ section.title }}</button></div></section>

            <section v-if="loading" class="h-96 animate-pulse rounded-2xl bg-slate-100"></section>
            <section v-else-if="activeSection" class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm"><header class="flex flex-col gap-3 border-b border-slate-100 p-5 sm:flex-row sm:items-center sm:justify-between"><div><span class="text-[9px] font-black uppercase tracking-wider" :style="{ color: activeSection.color }">{{ isGeography ? 'Peta Sebaran Geografis' : safeChartType(activeSection) }}</span><h2 class="mt-1 text-xl font-bold text-slate-900">{{ activeSection.title }}</h2><p class="mt-1 text-xs text-slate-400">{{ activeRows.length }} kategori · total {{ formatValue(activeSection.value, activeSection.format) }}</p></div><div class="flex flex-wrap items-center gap-2"><div v-if="!isChronologicalSection(activeSection)" class="inline-flex items-center rounded-xl bg-slate-100 p-1" role="group" aria-label="Urutan data grafik"><button type="button" class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-bold transition" :class="sortDirection === 'desc' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500'" @click="sortDirection = 'desc'"><BarsArrowDownIcon class="h-3.5 w-3.5" />DESC</button><button type="button" class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-bold transition" :class="sortDirection === 'asc' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500'" @click="sortDirection = 'asc'"><BarsArrowUpIcon class="h-3.5 w-3.5" />ASC</button></div><button class="inline-flex items-center justify-center gap-1.5 rounded-xl border border-slate-200 px-4 py-2.5 text-xs font-bold text-slate-600 hover:bg-slate-50" @click="detail = activeSection"><EyeIcon class="h-4 w-4" />Lihat Detail Lengkap</button></div></header><div class="grid lg:grid-cols-[1.15fr_.85fr]"><div class="min-w-0 border-b border-slate-100 p-4 lg:border-b-0 lg:border-r"><PatientGeographyMap v-if="isGeography" :rows="activeRows" :accent-color="activeSection.color" :selected-region="selectedGeography" @select-region="toggleGeography" /><VueApexCharts v-else-if="hasChartData(activeSection)" :key="`${activeSection.id}-${fromState}-${toState}`" :type="safeChartType(activeSection)" :height="Math.min(560, chartHeight(activeSection))" :options="chartOptions(activeSection)" :series="chartSeries(activeSection)" /><div v-else class="grid h-72 place-items-center text-sm text-slate-400">Belum ada seri numerik.</div></div><div class="max-h-[560px] divide-y divide-slate-100 overflow-auto"><article v-for="(row, index) in activeRows" :key="row.label" class="grid grid-cols-[30px_minmax(0,1fr)_auto] items-center gap-3 px-4 py-3 transition" :class="isGeography ? (selectedGeography === row.label ? 'cursor-pointer bg-orange-50/80' : 'cursor-pointer hover:bg-slate-50') : ''" @click="isGeography && toggleGeography(row.label)"><span class="grid h-7 w-7 place-items-center rounded-lg text-[10px] font-black text-white" :style="{ background: isGeography && selectedGeography === row.label ? '#ea580c' : activeSection.color }">{{ index + 1 }}</span><div class="min-w-0"><strong class="block truncate text-xs text-slate-700" :title="row.label">{{ row.label }}</strong><div class="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-100"><i class="block h-full rounded-full" :style="{ width: `${Math.max(3, Math.max(...row.values.map(value => Number(value.value || 0))) / activeMaximum * 100)}%`, background: isGeography && selectedGeography === row.label ? '#ea580c' : activeSection.color }"></i></div></div><b class="text-xs text-slate-900">{{ formatValue(row.values?.[0]?.value || 0, row.values?.[0]?.format) }}</b></article></div></div></section>
            <div v-else class="grid min-h-72 place-items-center rounded-2xl border border-dashed border-slate-300 bg-white text-sm text-slate-400">Tidak ada data pada periode ini.</div>

            <MjknSummaryPanel v-if="props.report === 'rawat-jalan' && mjknState" :mjkn="mjknState" :loading="loading" />

            <section v-if="props.report === 'rawat-jalan' && activeTopSection" class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm"><header class="flex flex-col gap-3 border-b border-slate-100 p-5 sm:flex-row sm:items-center sm:justify-between"><div><p class="text-[10px] font-black uppercase tracking-wider text-teal-600">Analitik Top 10 Rawat Jalan</p><div class="mt-3 flex flex-wrap gap-2"><button v-for="tab in [['disease','Penyakit'],['procedure','Prosedur ICD-9'],['billing','Tindakan Billing']]" :key="tab[0]" class="rounded-xl px-4 py-2 text-xs font-bold" :class="topTab === tab[0] ? 'bg-teal-600 text-white shadow' : 'border border-slate-200 bg-slate-50 text-slate-500'" @click="topTab = tab[0]">{{ tab[1] }}</button></div></div><div class="inline-flex items-center self-start rounded-xl bg-slate-100 p-1 sm:self-center" role="group" aria-label="Urutan Top 10"><button type="button" class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-bold transition" :class="topSortDirection === 'desc' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500'" @click="topSortDirection = 'desc'"><BarsArrowDownIcon class="h-3.5 w-3.5" />DESC</button><button type="button" class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-bold transition" :class="topSortDirection === 'asc' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500'" @click="topSortDirection = 'asc'"><BarsArrowUpIcon class="h-3.5 w-3.5" />ASC</button></div></header><div class="divide-y divide-slate-100"><article v-for="(row, index) in activeTopRows" :key="row.label" class="grid grid-cols-[32px_minmax(0,1fr)_auto] items-center gap-3 px-5 py-3"><span class="grid h-7 w-7 place-items-center rounded-lg bg-teal-50 text-[10px] font-black text-teal-700">{{ index + 1 }}</span><div class="min-w-0"><strong class="block truncate text-xs text-slate-700" :title="row.label">{{ row.label }}</strong><div class="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-100"><i class="block h-full rounded-full bg-gradient-to-r from-teal-500 to-emerald-400" :style="{ width: `${Math.max(3, Number(row.values?.[0]?.value || 0) / topMaximum * 100)}%` }"></i></div></div><b class="text-sm text-slate-900">{{ formatValue(row.values?.[0]?.value || 0, row.values?.[0]?.format) }}</b></article><div v-if="!activeTopRows.length" class="p-12 text-center text-sm text-slate-400">Belum ada data untuk kategori ini.</div></div></section>
        </template>

        <div v-if="detail" class="fixed inset-0 z-[100] grid place-items-center bg-slate-950/45 p-4 backdrop-blur-sm" @click.self="detail = null"><section class="max-h-[90vh] w-full max-w-5xl overflow-hidden rounded-2xl bg-white shadow-2xl"><header class="flex items-start justify-between border-b border-slate-100 p-5"><div><p class="text-[9px] font-black uppercase tracking-wider" :style="{ color: detail.color }">Detail Visualisasi</p><h2 class="mt-1 text-xl font-bold text-slate-900">{{ detail.title }}</h2></div><button class="grid h-9 w-9 place-items-center rounded-lg bg-slate-100" @click="detail = null"><XMarkIcon class="h-5 w-5" /></button></header><div class="max-h-[72vh] overflow-auto p-5"><div v-if="isGeographySection(detail)" class="mb-5"><PatientGeographyMap :rows="detail.rows" :accent-color="detail.color" :height="380" /></div><div v-else-if="hasChartData(detail)" class="mb-5 overflow-auto rounded-xl border border-slate-100"><VueApexCharts :type="safeChartType(detail)" :height="chartHeight(detail)" :options="chartOptions(detail)" :series="chartSeries(detail)" /></div><div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3"><article v-for="row in detail.rows" :key="row.label" class="rounded-xl border border-slate-200 bg-slate-50 p-4"><strong class="block truncate text-xs text-slate-800">{{ row.label }}</strong><div class="mt-3 flex flex-wrap gap-4"><span v-for="value in row.values" :key="value.label"><small class="block text-[9px] text-slate-400">{{ value.label }}</small><b class="text-base text-slate-900">{{ formatValue(value.value, value.format) }}</b></span></div></article></div></div></section></div>
    </div>
</template>
