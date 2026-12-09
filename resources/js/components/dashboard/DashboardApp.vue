<script setup>
import axios from 'axios';
import { computed, defineAsyncComponent, nextTick, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import { ArrowPathIcon, BanknotesIcon, BuildingOffice2Icon, Cog6ToothIcon, ExclamationTriangleIcon, UserGroupIcon, XMarkIcon } from '@heroicons/vue/24/outline';
import StatCard from './StatCard.vue';
import MjknSummaryPanel from '../shared/MjknSummaryPanel.vue';
import SatusehatSummaryPanel from '../shared/SatusehatSummaryPanel.vue';
import LoadingAlertBanner from '../shared/LoadingAlertBanner.vue';
import UppDashboardPanel from './UppDashboardPanel.vue';
import InnovationDashboardPanel from './InnovationDashboardPanel.vue';

const VueApexCharts = defineAsyncComponent(() => import('vue3-apexcharts'));

axios.defaults.headers.common['X-CSRF-TOKEN'] = document.querySelector('meta[name="csrf-token"]')?.content || '';
axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';
axios.defaults.headers.common.Accept = 'application/json';

const props = defineProps({
    connected: Boolean,
    statistics: Object,
    revenue: Array,
    targets: Object,
    settings: Object,
    upp: { type: Object, default: null },
    innovations: { type: Object, default: null },
    filter: Object,
    endpoints: Object,
    capabilities: Object,
});
const state = reactive({ statistics: props.statistics || { series: [], summary: {} }, targets: props.targets || {}, connected: props.connected });
const defaultChartPeriod = props.filter.displayMode === 'week'
    ? 'weekly'
    : (props.filter.displayMode === 'month' ? 'monthly_weeks' : (props.filter.displayMode === 'today' ? 'daily' : 'monthly'));
const filter = reactive({
    mode: props.filter.displayMode,
    from: props.filter.from,
    to: props.filter.to,
    selectedMonth: props.filter.selectedMonth,
    period: defaultChartPeriod,
    year: props.statistics?.year || new Date().getFullYear(),
    month: props.statistics?.month || new Date().getMonth() + 1,
});
const bucketGrouping = ref(props.filter.displayMode === 'month' ? 'weeks' : 'days');
const loading = ref(false);
const navigating = ref(false);
const loadingAlertMessage = ref('Sedang mengambil dan menyiapkan data Dashboard Utama...');
const isBusyLoading = computed(() => loading.value || navigating.value);
const error = ref('');
const targetOpen = ref(false);
const targetSaving = ref(false);
const targetMessage = ref('');
const targetForm = reactive({ month: props.targets?.month || props.filter.selectedMonth, ralan: Number(props.targets?.ralan_target || 0), ranap: Number(props.targets?.ranap_target || 0), igd: Number(props.targets?.igd_target || 0) });
let refreshTimer;

const summary = computed(() => state.statistics.summary || {});
const trend = (current, previous) => previous > 0 ? Math.round((current - previous) / previous * 1000) / 10 : current > 0 ? 100 : 0;
const formatCurrency = (value) => `Rp ${Math.round(Number(value || 0)).toLocaleString('id-ID')}`;

const rawSeries = computed(() => state.statistics.series || []);
const canToggleWeekGrouping = computed(() =>
    rawSeries.value.length > 7 && rawSeries.value.every((row) => /^\d{4}-\d{2}-\d{2}$/.test(String(row.bucket || ''))),
);

const displaySeries = computed(() => {
    if (!canToggleWeekGrouping.value || bucketGrouping.value !== 'weeks') {
        return rawSeries.value;
    }
    const grouped = new Map();
    const monthSet = new Set(rawSeries.value.map((row) => String(row.bucket).slice(0, 7)));
    const multipleMonths = monthSet.size > 1;

    rawSeries.value.forEach((row) => {
        const bucket = String(row.bucket || '');
        const ym = bucket.slice(0, 7);
        const day = Number.parseInt(bucket.slice(8, 10), 10) || 1;
        const week = Math.min(5, Math.max(1, Math.ceil(day / 7)));
        const key = `${ym}-W${week}`;
        if (!grouped.has(key)) {
            const range = week === 1 ? '1-7' : week === 2 ? '8-14' : week === 3 ? '15-21' : week === 4 ? '22-28' : '29-akhir';
            const monthLabel = String(row.label || '').split(' ').slice(-1)[0] || ym;
            grouped.set(key, {
                bucket: key,
                label: multipleMonths ? `Minggu ${week} (${monthLabel})` : `Minggu ${week} (${range})`,
                ralan: 0,
                ranap: 0,
                igd: 0,
                mjkn_booking: 0,
                mjkn_checkin: 0,
                mjkn_batal: 0,
                satusehat_sent: 0,
                satusehat_total: 0,
                satusehat_percentage: 0,
                satusehat_condition_sent: 0,
                satusehat_condition_visits: 0,
                satusehat_condition_percentage: 0,
                satusehat_basic_sent: 0,
                satusehat_supporting_sent: 0,
                satusehat_all_sent: 0,
                satusehat_overall_score: 0,
            });
        }
        const entry = grouped.get(key);
        entry.ralan += Number(row.ralan || 0);
        entry.ranap += Number(row.ranap || 0);
        entry.igd += Number(row.igd || 0);
        entry.mjkn_booking += Number(row.mjkn_booking || 0);
        entry.mjkn_checkin += Number(row.mjkn_checkin || 0);
        entry.mjkn_batal += Number(row.mjkn_batal || 0);
        entry.satusehat_sent += Number(row.satusehat_sent || 0);
        entry.satusehat_total += Number(row.satusehat_total || 0);
        entry.satusehat_condition_sent += Number(row.satusehat_condition_sent || 0);
        entry.satusehat_condition_visits += Number(row.satusehat_condition_visits || 0);
        entry.satusehat_basic_sent += Number(row.satusehat_basic_sent || 0);
        entry.satusehat_supporting_sent += Number(row.satusehat_supporting_sent || 0);
        entry.satusehat_all_sent += Number(row.satusehat_all_sent || 0);
        entry.satusehat_percentage = entry.satusehat_total > 0
            ? Math.round((entry.satusehat_sent / entry.satusehat_total) * 1000) / 10
            : 0;
        entry.satusehat_condition_percentage = entry.satusehat_total > 0
            ? Math.round((Math.min(entry.satusehat_total, entry.satusehat_condition_visits) / entry.satusehat_total) * 1000) / 10
            : 0;
        entry.satusehat_overall_score = entry.satusehat_total > 0
            ? Math.round(((entry.satusehat_percentage + entry.satusehat_condition_percentage) / 2) * 10) / 10
            : 0;
    });

    return Array.from(grouped.values());
});

const seriesValues = (key) => displaySeries.value.map((row) => Number(row[key]) || 0);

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

const revenueRows = computed(() => props.revenue || []);
const showRevenuePanel = computed(() => Boolean(props.capabilities?.viewFinancial) || revenueRows.value.length > 0);
const revenueTotals = computed(() => revenueRows.value.reduce((acc, row) => ({
    total: acc.total + Number(row.total || 0),
    rawat_jalan: acc.rawat_jalan + Number(row.rawat_jalan || 0),
    rawat_inap: acc.rawat_inap + Number(row.rawat_inap || 0),
    farmasi: acc.farmasi + Number(row.farmasi || 0),
    lainnya: acc.lainnya + Number(row.lainnya || 0),
}), { total: 0, rawat_jalan: 0, rawat_inap: 0, farmasi: 0, lainnya: 0 }));

const cards = computed(() => [
    { title: 'Total Pasien Rawat Jalan', value: summary.value.ralan_selected || 0, change: trend(summary.value.ralan_selected || 0, summary.value.ralan_previous_selected || 0), key: 'ralan', tone: { color: '#0d9488' }, icon: UserGroupIcon, href: serviceReportUrl('ralan') },
    { title: 'Pasien Rawat Inap', value: summary.value.ranap_selected || 0, change: trend(summary.value.ranap_selected || 0, summary.value.ranap_previous_selected || 0), key: 'ranap', tone: { color: '#6366f1' }, icon: BuildingOffice2Icon, href: serviceReportUrl('ranap') },
    { title: 'Kunjungan IGD', value: summary.value.igd_selected || 0, change: trend(summary.value.igd_selected || 0, summary.value.igd_previous_selected || 0), key: 'igd', tone: { color: '#f43f5e' }, icon: ExclamationTriangleIcon, href: serviceReportUrl('igd') },
    ...(showRevenuePanel.value ? [{ title: 'Total Pendapatan', value: revenueTotals.value.total, change: 0, key: 'revenue', tone: { color: '#f59e0b' }, icon: BanknotesIcon }] : []),
]);

const chartSeries = computed(() => [{ name: 'Rawat Jalan', data: seriesValues('ralan') }, { name: 'Rawat Inap', data: seriesValues('ranap') }, { name: 'IGD', data: seriesValues('igd') }]);
const hasServiceChartData = computed(() => displaySeries.value.length > 0 && chartSeries.value.some((item) => item.data.some((value) => Number(value) > 0)));
const trendCategories = computed(() => displaySeries.value.map((row) => row.label));

const mjknSeries = computed(() => [
    { name: 'Booking MJKN', data: seriesValues('mjkn_booking') },
    { name: 'Check-in MJKN', data: seriesValues('mjkn_checkin') },
    { name: 'Batal MJKN', data: seriesValues('mjkn_batal') },
]);
const mjknPanel = computed(() => state.statistics.mjkn || null);

const satusehatPanel = computed(() => state.statistics.satusehat || null);
const satusehatFrom = computed(() => state.statistics.from || filter.from);
const satusehatTo = computed(() => state.statistics.to || filter.to);
const satusehatSentSeries = computed(() => seriesValues('satusehat_sent'));
const satusehatTotalSeries = computed(() => seriesValues('satusehat_total'));
const satusehatPercentageSeries = computed(() => seriesValues('satusehat_percentage'));
const satusehatBasicSeries = computed(() => seriesValues('satusehat_basic_sent'));
const satusehatSupportingSeries = computed(() => seriesValues('satusehat_supporting_sent'));
const satusehatAllSeries = computed(() => seriesValues('satusehat_all_sent'));
const satusehatConditionSentSeries = computed(() => seriesValues('satusehat_condition_sent'));
const satusehatConditionPercentageSeries = computed(() => seriesValues('satusehat_condition_percentage'));
const satusehatOverallScoreSeries = computed(() => seriesValues('satusehat_overall_score'));

const revenueSeries = computed(() => [
    { name: 'Rawat Jalan', data: revenueRows.value.map((row) => Math.round(Number(row.rawat_jalan || 0))) },
    { name: 'Rawat Inap', data: revenueRows.value.map((row) => Math.round(Number(row.rawat_inap || 0))) },
    { name: 'Farmasi', data: revenueRows.value.map((row) => Math.round(Number(row.farmasi || 0))) },
    { name: 'Deposit / Lainnya', data: revenueRows.value.map((row) => Math.round(Number(row.lainnya || 0))) },
]);

const revenueChartOptions = computed(() => ({
    chart: { stacked: true, toolbar: { show: false }, zoom: { enabled: false }, fontFamily: 'inherit', foreColor: '#64748b', animations: { enabled: true, speed: 240, dynamicAnimation: { enabled: false } } },
    colors: ['#0d9488', '#6366f1', '#f59e0b', '#0ea5e9'],
    plotOptions: { bar: { borderRadius: 5, columnWidth: '48%', dataLabels: { total: { enabled: true, formatter: (val) => formatCurrency(val), style: { fontSize: '10px', fontWeight: 700, color: '#334155' } } } } },
    dataLabels: { enabled: false },
    grid: { borderColor: '#e2e8f0', strokeDashArray: 4, padding: { top: 14 } },
    xaxis: { categories: revenueRows.value.map((row) => row.tanggal), labels: { rotate: -25, style: { colors: '#94a3b8', fontSize: '10px' } } },
    yaxis: { min: 0, forceNiceScale: true, labels: { formatter: (value) => formatCurrency(value) } },
    legend: { position: 'top', horizontalAlign: 'right', fontSize: '11px' },
    tooltip: { shared: true, intersect: false, y: { formatter: (value) => formatCurrency(value) } },
}));

const chartOptions = computed(() => ({ chart: { toolbar: { show: false }, zoom: { enabled: false }, fontFamily: 'inherit', animations: { enabled: true, speed: 240, dynamicAnimation: { enabled: false } }, events: { dataPointSelection: (_event, _context, config) => navigateToService(config.seriesIndex), legendClick: (_context, seriesIndex) => { navigateToService(seriesIndex); return false; } } }, colors: ['#0d9488', '#6366f1', '#f43f5e'], stroke: { curve: 'smooth', width: 3 }, markers: { size: 5, hover: { size: 7 } }, dataLabels: { enabled: true, offsetY: -8, formatter: (value) => Number(value).toLocaleString('id-ID'), style: { fontSize: '10px', fontWeight: 700 }, background: { enabled: true, borderRadius: 4, padding: 4, opacity: .88, borderWidth: 0 } }, grid: { borderColor: '#e2e8f0', strokeDashArray: 4, padding: { top: 18 } }, xaxis: { categories: trendCategories.value, labels: { style: { colors: '#94a3b8', fontSize: '10px' } } }, yaxis: { min: 0, forceNiceScale: true, labels: { formatter: (value) => Math.round(value).toLocaleString('id-ID') } }, legend: { position: 'top', horizontalAlign: 'right', onItemClick: { toggleDataSeries: false } }, tooltip: { shared: true, followCursor: true, y: { formatter: (value, { seriesIndex }) => `${Number(value).toLocaleString('id-ID')} kunjungan · klik ke dashboard ${['Rawat Jalan', 'Rawat Inap', 'IGD'][seriesIndex]}` } } }));

const periodLabels = {
    today: 'Hari Ini',
    week: 'Mingguan (7 Hari)',
    month: 'Bulan (Minggu 1-4)',
    range: 'Rentang Tanggal',
    months_3: '3 Bulan Terakhir',
    months_6: '6 Bulan Terakhir',
    months_9: '9 Bulan Terakhir',
};

const loadChart = async () => {
    loading.value = true;
    loadingAlertMessage.value = `Memuat data statistik periode ${filter.period} (${filter.from} s/d ${filter.to})...`;
    error.value = '';
    try {
        const { data } = await axios.get(props.endpoints.data, { params: { period: filter.period, year: filter.year, month: filter.month, from: filter.from, to: filter.to } });
        state.statistics = data;
        state.targets = data.targets || state.targets;
        state.connected = true;
        bucketGrouping.value = filter.period === 'monthly_weeks' ? 'weeks' : 'days';
    } catch (exception) {
        error.value = exception.response?.data?.message || 'Data dashboard tidak dapat dimuat.';
    } finally {
        loading.value = false;
    }
};

const applyDisplayFilter = async () => {
    const label = periodLabels[filter.mode] || 'Periode Terpilih';
    const rangeDetail = filter.mode === 'range'
        ? `${filter.from} s/d ${filter.to}`
        : (filter.mode === 'month' ? `Bulan ${filter.selectedMonth}` : label);
    loadingAlertMessage.value = `Memuat data Dashboard Utama untuk ${rangeDetail}...`;
    navigating.value = true;
    await nextTick();
    const params = new URLSearchParams({ display_mode: filter.mode });
    if (filter.mode === 'range') { params.set('from', filter.from); params.set('to', filter.to); }
    if (filter.mode === 'month') params.set('selected_month', filter.selectedMonth);
    window.location.assign(`${props.endpoints.dashboard}?${params}`);
};
const selectDisplayMode = (value) => {
    filter.mode = value;
    if (['today', 'week', 'months_3', 'months_6', 'months_9'].includes(value)) applyDisplayFilter();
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
        <section class="overflow-hidden rounded-3xl bg-gradient-to-r from-teal-600 to-emerald-500 p-6 text-white shadow-xl md:p-8"><div class="max-w-3xl"><span class="rounded-full bg-white/15 px-3 py-1 text-[10px] font-bold uppercase tracking-wider">Dashboard Eksekutif</span><h1 class="mt-4 text-3xl font-bold tracking-tight md:text-4xl">Monitor Kinerja Rumah Sakit</h1><p class="mt-2 text-sm text-white/80">Pantau pelayanan, tren pasien, Satu Sehat, Mobile JKN, pendapatan, mutu UPP, inovasi, dan target operasional dalam satu tampilan.</p><div class="mt-5 inline-flex items-center gap-2 rounded-full bg-white/15 px-3 py-2 text-xs"><span class="h-2 w-2 rounded-full" :class="state.connected ? 'bg-lime-300' : 'bg-rose-300'"></span>{{ state.connected ? 'SIMRS terhubung' : 'Sumber SIMRS tidak tersedia' }}</div></div></section>

        <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"><div class="flex flex-col gap-4 xl:flex-row xl:items-end"><div class="min-w-52"><p class="text-[10px] font-bold uppercase tracking-wider text-teal-600">Periode Data</p><strong class="text-sm text-slate-800">Atur cakupan dashboard</strong><span class="mt-0.5 block text-[11px] text-slate-400">{{ filter.from }} s/d {{ filter.to }}</span></div><div class="flex flex-1 flex-wrap gap-2"><button v-for="option in [['today','Hari Ini'],['week','Mingguan (Per Hari)'],['month','Bulan (Minggu 1-4)'],['range','Rentang'],['months_3','3 Bulan'],['months_6','6 Bulan'],['months_9','9 Bulan']]" :key="option[0]" type="button" class="rounded-xl border px-3 py-2 text-xs font-semibold transition disabled:opacity-50" :class="filter.mode === option[0] ? 'border-teal-500 bg-teal-50 text-teal-700 shadow-xs' : 'border-slate-200 text-slate-500 hover:border-teal-300 hover:bg-slate-50'" :disabled="isBusyLoading" @click="selectDisplayMode(option[0])">{{ option[1] }}</button></div><div v-if="filter.mode === 'range'" class="flex gap-2"><input v-model="filter.from" type="date" class="rounded-xl border border-slate-200 px-3 py-2 text-xs"><input v-model="filter.to" type="date" class="rounded-xl border border-slate-200 px-3 py-2 text-xs"></div><input v-if="filter.mode === 'month'" v-model="filter.selectedMonth" type="month" class="rounded-xl border border-slate-200 px-3 py-2 text-xs"><button v-if="['range','month'].includes(filter.mode)" type="button" class="rounded-xl bg-teal-600 px-5 py-2.5 text-xs font-bold text-white shadow-md hover:bg-teal-700 disabled:opacity-50" :disabled="isBusyLoading" @click="applyDisplayFilter">{{ navigating ? 'Memuat...' : 'Terapkan' }}</button></div></section>

        <LoadingAlertBanner :visible="isBusyLoading" title="Memuat Data Dashboard Utama" :message="loadingAlertMessage" tone="teal" />

        <div v-if="error" class="flex items-center justify-between rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-700"><span>{{ error }}</span><button class="inline-flex items-center gap-2 font-bold" @click="loadChart"><ArrowPathIcon class="h-4 w-4" />Coba Lagi</button></div>

        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4"><StatCard v-for="card in cards" :key="card.title" v-bind="card" :values="card.key === 'revenue' ? revenueRows.map(row => Number(row.total || 0)) : seriesValues(card.key)" :loading="loading" /></section>

        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="flex flex-col gap-4 border-b border-slate-100 pb-4 xl:flex-row xl:items-end xl:justify-between">
                <div>
                    <p class="text-[10px] font-bold uppercase tracking-wider text-teal-600">Tren Pelayanan</p>
                    <h2 class="mt-1 text-xl font-bold text-slate-900">Statistik Pelayanan</h2>
                    <div v-if="capabilities.viewServiceReports" class="mt-3 flex flex-wrap gap-2">
                        <a v-for="link in [['ralan','Rawat Jalan','#0d9488'],['ranap','Rawat Inap','#6366f1'],['igd','IGD','#f43f5e']]" :key="link[0]" :href="serviceReportUrl(link[0])" class="rounded-full border px-3 py-1.5 text-[10px] font-bold transition hover:-translate-y-0.5" :style="{ color: link[2], borderColor: `${link[2]}55`, backgroundColor: `${link[2]}0d` }">Buka {{ link[1] }} →</a>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <div v-if="canToggleWeekGrouping" class="inline-flex rounded-xl bg-slate-100 p-1" role="group" aria-label="Pengelompokan grafik">
                        <button type="button" class="rounded-lg px-3 py-1.5 text-xs font-bold transition" :class="bucketGrouping === 'weeks' ? 'bg-white text-teal-700 shadow-xs' : 'text-slate-500'" @click="bucketGrouping = 'weeks'">Minggu 1-4</button>
                        <button type="button" class="rounded-lg px-3 py-1.5 text-xs font-bold transition" :class="bucketGrouping === 'days' ? 'bg-white text-teal-700 shadow-xs' : 'text-slate-500'" @click="bucketGrouping = 'days'">Per Hari</button>
                    </div>
                    <select v-model="filter.period" class="rounded-xl border border-slate-200 px-3 py-2 text-xs" @change="loadChart">
                        <option value="daily">Harian (Per Tanggal)</option>
                        <option value="weekly">Mingguan (Per Hari)</option>
                        <option value="monthly_weeks">Bulanan (Minggu 1-4)</option>
                        <option value="monthly">Bulanan (12 Bulan)</option>
                        <option value="yearly">Tahunan</option>
                    </select>
                    <select v-model.number="filter.year" class="rounded-xl border border-slate-200 px-3 py-2 text-xs" @change="loadChart"><option v-for="year in 6" :key="year" :value="new Date().getFullYear() - 5 + year">{{ new Date().getFullYear() - 5 + year }}</option></select>
                    <select v-model.number="filter.month" class="rounded-xl border border-slate-200 px-3 py-2 text-xs" @change="loadChart"><option v-for="month in 12" :key="month" :value="month">Bulan {{ month }}</option></select>
                    <button class="inline-flex items-center gap-2 rounded-xl bg-slate-900 px-4 py-2 text-xs font-bold text-white disabled:opacity-50" :disabled="loading" @click="loadChart"><ArrowPathIcon class="h-4 w-4" :class="loading ? 'animate-spin' : ''" />Perbarui</button>
                </div>
            </div>
            <div v-if="loading" class="mt-5 h-80 animate-pulse rounded-xl bg-slate-100"></div>
            <VueApexCharts v-else-if="hasServiceChartData" class="mt-5 cursor-pointer" type="line" height="360" :options="chartOptions" :series="chartSeries" />
            <div v-else class="mt-5 grid h-72 place-items-center rounded-xl border border-dashed border-slate-200 bg-slate-50 text-center text-sm text-slate-400">Belum ada data pelayanan untuk periode yang dipilih.</div>
        </section>

        <SatusehatSummaryPanel
            v-if="satusehatPanel"
            :satusehat="satusehatPanel"
            :series="displaySeries"
            :raw-series="rawSeries"
            :from="satusehatFrom"
            :to="satusehatTo"
            :display-mode="filter.mode"
            :data-endpoint="endpoints.data"
            :trend-categories="trendCategories"
            :sent-series="satusehatSentSeries"
            :total-series="satusehatTotalSeries"
            :percentage-series="satusehatPercentageSeries"
            :basic-series="satusehatBasicSeries"
            :supporting-series="satusehatSupportingSeries"
            :all-series="satusehatAllSeries"
            :condition-sent-series="satusehatConditionSentSeries"
            :condition-percentage-series="satusehatConditionPercentageSeries"
            :overall-score-series="satusehatOverallScoreSeries"
            :loading="loading"
        />

        <MjknSummaryPanel
            v-if="mjknPanel"
            :mjkn="mjknPanel"
            :trend-series="mjknSeries"
            :trend-categories="trendCategories"
            :visible-tabs="['trend', 'jenis']"
            default-tab="trend"
            title="Pemanfaatan Mobile JKN (MJKN)"
            subtitle="Ringkasan booking, jenis kunjungan, dan tren pemanfaatan Mobile JKN (referensi_mobilejkn_bpjs)."
            :loading="loading"
            :detail-href="capabilities.viewServiceReports ? (serviceReportUrl('ralan') || '') : ''"
        />

        <section v-if="showRevenuePanel" class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <header class="border-b border-slate-100 p-5">
                <p class="text-[10px] font-bold uppercase tracking-wider text-amber-600">Pendapatan</p>
                <h2 class="mt-1 text-xl font-bold text-slate-900">Tren Pendapatan</h2>
                <p class="mt-1 text-xs text-slate-400">Rekap penerimaan Rawat Jalan, Rawat Inap, Farmasi, dan Deposit pada periode {{ filter.from }} s/d {{ filter.to }}.</p>
            </header>
            <div class="grid gap-3 border-b border-slate-100 bg-slate-50/70 p-4 sm:grid-cols-2 xl:grid-cols-4">
                <article class="rounded-xl bg-white p-4 shadow-xs">
                    <small class="block text-[10px] font-bold uppercase text-slate-400">Total Pendapatan</small>
                    <strong class="mt-1 block text-xl text-slate-900">{{ formatCurrency(revenueTotals.total) }}</strong>
                </article>
                <article class="rounded-xl bg-white p-4 shadow-xs">
                    <small class="block text-[10px] font-bold uppercase text-slate-400">Rawat Jalan</small>
                    <strong class="mt-1 block text-xl text-teal-700">{{ formatCurrency(revenueTotals.rawat_jalan) }}</strong>
                </article>
                <article class="rounded-xl bg-white p-4 shadow-xs">
                    <small class="block text-[10px] font-bold uppercase text-slate-400">Rawat Inap</small>
                    <strong class="mt-1 block text-xl text-indigo-700">{{ formatCurrency(revenueTotals.rawat_inap) }}</strong>
                </article>
                <article class="rounded-xl bg-white p-4 shadow-xs">
                    <small class="block text-[10px] font-bold uppercase text-slate-400">Farmasi &amp; Deposit</small>
                    <strong class="mt-1 block text-xl text-amber-600">{{ formatCurrency(revenueTotals.farmasi + revenueTotals.lainnya) }}</strong>
                </article>
            </div>
            <div class="p-5">
                <VueApexCharts v-if="revenueRows.length" type="bar" height="320" :options="revenueChartOptions" :series="revenueSeries" />
                <div v-else class="grid h-60 place-items-center rounded-xl border border-dashed border-slate-200 bg-slate-50 text-center text-sm text-slate-400">Belum ada data pendapatan tercatat untuk periode yang dipilih.</div>
            </div>
        </section>

        <section><div class="mb-3 flex items-center justify-between"><h2 class="text-xl font-bold text-slate-900">Target Bulanan</h2><button v-if="capabilities.manageTargets" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 text-xs font-bold text-slate-600" @click="targetOpen = true"><Cog6ToothIcon class="h-4 w-4" />Atur Target</button></div><div class="grid gap-4 md:grid-cols-3"><article v-for="target in [['Rawat Jalan','ralan'],['Rawat Inap','ranap'],['IGD','igd']]" :key="target[1]" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"><p class="text-xs font-bold text-slate-500">Target {{ target[0] }}</p><div class="mt-3 flex items-end justify-between"><strong class="text-3xl text-slate-900">{{ Number(summary[`${target[1]}_month`] || 0).toLocaleString('id-ID') }}</strong><span class="text-xs text-slate-400">/ {{ Number(state.targets[`${target[1]}_target`] || 0).toLocaleString('id-ID') }}</span></div><div class="mt-4 h-2 overflow-hidden rounded-full bg-slate-100"><span class="block h-full rounded-full bg-teal-500" :style="{ width: `${Math.min(100, (summary[`${target[1]}_month`] || 0) / Math.max(1, state.targets[`${target[1]}_target`] || 0) * 100)}%` }"></span></div></article></div></section>

        <UppDashboardPanel v-if="upp" :upp="upp" />

        <InnovationDashboardPanel v-if="innovations" :innovations="innovations" />

        <div v-if="targetOpen" class="fixed inset-0 z-[100] grid place-items-center bg-slate-950/45 p-4 backdrop-blur-sm" @click.self="targetOpen = false"><form class="w-full max-w-lg rounded-2xl bg-white p-6 shadow-2xl" @submit.prevent="saveTargets"><div class="flex items-start justify-between"><div><p class="text-[10px] font-bold uppercase tracking-wider text-teal-600">Administrasi</p><h2 class="mt-1 text-xl font-bold text-slate-900">Atur Target Pelayanan</h2></div><button type="button" class="grid h-9 w-9 place-items-center rounded-lg bg-slate-100" @click="targetOpen = false"><XMarkIcon class="h-5 w-5" /></button></div><div class="mt-5 grid gap-4"><label class="grid gap-1 text-xs font-bold text-slate-600">Bulan<input v-model="targetForm.month" type="month" class="h-11 rounded-xl border border-slate-200 px-3"></label><label v-for="item in [['ralan','Rawat Jalan'],['ranap','Rawat Inap'],['igd','IGD']]" :key="item[0]" class="grid gap-1 text-xs font-bold text-slate-600">Target {{ item[1] }}<input v-model.number="targetForm[item[0]]" type="number" min="0" class="h-11 rounded-xl border border-slate-200 px-3"></label></div><p class="mt-3 min-h-5 text-xs text-teal-600">{{ targetMessage }}</p><button class="mt-2 w-full rounded-xl bg-teal-600 px-4 py-3 text-sm font-bold text-white disabled:opacity-50" :disabled="targetSaving">{{ targetSaving ? 'Menyimpan...' : 'Simpan Target' }}</button></form></div>
    </div>
</template>
