<script setup>
import { computed, defineAsyncComponent, nextTick, ref } from 'vue';
import { ArrowDownTrayIcon, ArrowPathIcon, BanknotesIcon, BarsArrowDownIcon, BarsArrowUpIcon, BuildingOffice2Icon, CalendarDaysIcon, ChartBarIcon, ChevronLeftIcon, ChevronRightIcon, CreditCardIcon, DocumentChartBarIcon, MagnifyingGlassIcon, UserGroupIcon } from '@heroicons/vue/24/outline';
import LoadingAlertBanner from '../shared/LoadingAlertBanner.vue';

const VueApexCharts = defineAsyncComponent(() => import('vue3-apexcharts'));

const props = defineProps({
    module: String,
    report: String,
    moduleLabel: String,
    title: String,
    connected: Boolean,
    from: String,
    to: String,
    summary: Object,
    summaryFormats: { type: Object, default: () => ({}) },
    sections: Array,
    routes: Object,
});

const fromDate = ref(props.from);
const toDate = ref(props.to);
const search = ref('');
const page = ref(1);
const perPage = 12;
const loading = ref(false);
const sortDirection = ref('desc');

const isRevenueDashboard = computed(() => props.report === 'dashboard-pendapatan');

const primarySection = computed(() => props.sections?.[0] || { columns: {}, formats: {}, rows: [] });
const trendSection = computed(() => isRevenueDashboard.value ? (props.sections?.[1] || null) : null);

const rows = computed(() => {
    if (isRevenueDashboard.value) {
        return (primarySection.value.rows || []).map((row) => ({ ...row, _section: primarySection.value.title }));
    }

    return (props.sections || []).flatMap((section) => (section.rows || []).map((row) => ({ ...row, _section: section.title })));
});

const multipleSections = computed(() => !isRevenueDashboard.value && (props.sections || []).length > 1);
const columns = computed(() => ({ ...(multipleSections.value ? { _section: 'Kelompok' } : {}), ...(primarySection.value.columns || {}) }));
const formats = computed(() => ({ ...(multipleSections.value ? { _section: null } : {}), ...(primarySection.value.formats || {}) }));
const filteredRows = computed(() => rows.value.filter((row) => Object.values(row).some((value) => String(value ?? '').toLowerCase().includes(search.value.toLowerCase()))));
const totalPages = computed(() => Math.max(1, Math.ceil(filteredRows.value.length / perPage)));
const visibleRows = computed(() => filteredRows.value.slice((page.value - 1) * perPage, page.value * perPage));
const numericKeys = computed(() => Object.keys(formats.value).filter((key) => ['number', 'currency'].includes(formats.value[key])));
const categoryKey = computed(() => Object.keys(columns.value).find((key) => !numericKeys.value.includes(key) && !['kode', 'kd_rek', 'tipe', 'balance'].includes(key)) || Object.keys(columns.value)[0]);

const chartRows = computed(() => {
    const dir = sortDirection.value === 'asc' ? 1 : -1;
    return [...rows.value]
        .sort((a, b) => (Number(a.total ?? a.saldo_akhir ?? a.debet ?? 0) - Number(b.total ?? b.saldo_akhir ?? b.debet ?? 0)) * dir)
        .slice(0, 20);
});
const labels = computed(() => chartRows.value.map((row) => String(row[categoryKey.value] ?? row.nm_rek ?? row.cara_bayar ?? '-')));
const currency = computed(() => Object.values(formats.value).includes('currency'));

const formatRupiah = (value) => `Rp ${Number(value || 0).toLocaleString('id-ID')}`;
const formatNumber = (value) => Number(value || 0).toLocaleString('id-ID');
const formatValue = (value, key = '') => {
    if (formats.value[key] === 'currency') return formatRupiah(value);
    if (formats.value[key] === 'number') return formatNumber(value);

    return currency.value ? formatRupiah(value) : formatNumber(value);
};

const summaryCardFormat = (label) => {
    if (props.summaryFormats?.[label]) return props.summaryFormats[label];
    if (/jumlah/i.test(label)) return 'number';

    return currency.value ? 'currency' : 'number';
};

const formatSummaryValue = (label, value) => summaryCardFormat(label) === 'currency' ? formatRupiah(value) : formatNumber(value);

const revenueTotal = computed(() => Math.max(0, rows.value.reduce((sum, row) => sum + Number(row.total || 0), 0)));
const maxMethodTotal = computed(() => Math.max(1, ...chartRows.value.map((row) => Number(row.total || 0))));

const summaryIcons = [BanknotesIcon, UserGroupIcon, BuildingOffice2Icon, CreditCardIcon];
const summaryTones = ['bg-teal-600', 'bg-indigo-500', 'bg-amber-500', 'bg-emerald-600'];
const summaryCards = computed(() => Object.entries(props.summary || {}));

const donutSeries = computed(() => chartRows.value.map((row) => Number(row.total || 0)));
const donutOptions = computed(() => ({
    chart: { toolbar: { show: false }, fontFamily: 'inherit', foreColor: '#64748b', animations: { enabled: true, speed: 240, dynamicAnimation: { enabled: false } } },
    labels: labels.value,
    colors: ['#0d9488', '#6366f1', '#f59e0b', '#f43f5e', '#06b6d4', '#8b5cf6', '#10b981', '#ec4899'],
    stroke: { width: 2, colors: ['#ffffff'] },
    dataLabels: { enabled: false },
    plotOptions: {
        pie: {
            donut: {
                size: '64%',
                labels: {
                    show: true,
                    total: {
                        show: true,
                        label: 'Total Non-BPJS',
                        formatter: () => formatRupiah(revenueTotal.value),
                    },
                },
            },
        },
    },
    legend: { position: 'bottom', fontSize: '11px' },
    tooltip: { y: { formatter: (value) => formatRupiah(value) } },
}));

const rawTrendRows = computed(() => trendSection.value?.rows || []);
const trendGrouping = ref('days');
const canGroupTrendByWeek = computed(() =>
    rawTrendRows.value.length > 7 && rawTrendRows.value.every((row) => /^\d{2}-\d{2}-\d{4}$/.test(String(row.periode || ''))),
);
const trendRows = computed(() => {
    if (!canGroupTrendByWeek.value || trendGrouping.value !== 'weeks') {
        return rawTrendRows.value;
    }
    const grouped = new Map();
    const months = new Set(rawTrendRows.value.map((row) => String(row.periode).slice(3)));
    const multiMonth = months.size > 1;
    rawTrendRows.value.forEach((row) => {
        const [dd, mm, yyyy] = String(row.periode).split('-');
        const day = Number.parseInt(dd, 10) || 1;
        const week = Math.min(5, Math.max(1, Math.ceil(day / 7)));
        const key = `${yyyy}-${mm}-W${week}`;
        if (!grouped.has(key)) {
            const range = week === 1 ? '1-7' : week === 2 ? '8-14' : week === 3 ? '15-21' : week === 4 ? '22-28' : '29-akhir';
            grouped.set(key, {
                periode: multiMonth ? `Minggu ${week} (${mm}/${yyyy})` : `Minggu ${week} (${range})`,
                rawat_jalan: 0,
                rawat_inap: 0,
                total: 0,
            });
        }
        const entry = grouped.get(key);
        entry.rawat_jalan += Number(row.rawat_jalan || 0);
        entry.rawat_inap += Number(row.rawat_inap || 0);
        entry.total += Number(row.total || 0);
    });
    return Array.from(grouped.values());
});
const trendSeries = computed(() => [
    { name: 'Rawat Jalan', data: trendRows.value.map((row) => Number(row.rawat_jalan || 0)) },
    { name: 'Rawat Inap', data: trendRows.value.map((row) => Number(row.rawat_inap || 0)) },
    { name: 'Total', data: trendRows.value.map((row) => Number(row.total || 0)) },
]);
const trendOptions = computed(() => ({
    chart: { toolbar: { show: false }, zoom: { enabled: false }, fontFamily: 'inherit', foreColor: '#64748b', animations: { enabled: true, speed: 240, dynamicAnimation: { enabled: false } } },
    colors: ['#0d9488', '#6366f1', '#f59e0b'],
    stroke: { curve: 'smooth', width: 3 },
    fill: { type: 'gradient', gradient: { opacityFrom: 0.3, opacityTo: 0.04, stops: [0, 90, 100] } },
    markers: { size: 3.5, hover: { size: 6 } },
    dataLabels: { enabled: false },
    xaxis: { categories: trendRows.value.map((row) => String(row.periode ?? '-')), labels: { rotate: -35, trim: true, hideOverlappingLabels: true, style: { colors: '#94a3b8', fontSize: '10px' } } },
    yaxis: { min: 0, forceNiceScale: true, labels: { formatter: (value) => value >= 1000000 ? `${(value / 1000000).toFixed(1).replace('.0', '')} jt` : formatNumber(Math.round(value)) } },
    grid: { borderColor: '#e2e8f0', strokeDashArray: 4 },
    legend: { position: 'top', horizontalAlign: 'right', fontSize: '11px' },
    tooltip: { shared: true, intersect: false, y: { formatter: (value) => formatRupiah(value) } },
}));

const barSeries = computed(() => {
    if (isRevenueDashboard.value) {
        return [
            { name: 'Rawat Jalan', data: chartRows.value.map((row) => Number(row.rawat_jalan || 0)) },
            { name: 'Rawat Inap', data: chartRows.value.map((row) => Number(row.rawat_inap || 0)) },
        ];
    }
    const keys = numericKeys.value.filter((key) => key !== 'total').slice(0, 4);
    const effective = keys.length ? keys : ['total'];

    return effective.map((key) => ({ name: columns.value[key] || key, data: chartRows.value.map((row) => Number(row[key] || 0)) }));
});

const barOptions = computed(() => ({
    chart: { toolbar: { show: false }, fontFamily: 'inherit', foreColor: '#64748b', animations: { enabled: true, speed: 240, dynamicAnimation: { enabled: false } } },
    labels: labels.value,
    colors: ['#0d9488', '#6366f1', '#f59e0b', '#f43f5e'],
    plotOptions: { bar: { horizontal: props.report !== 'saldo-bulanan', borderRadius: 5, barHeight: '66%' } },
    dataLabels: { enabled: false },
    xaxis: {
        categories: labels.value,
        labels: {
            rotate: -35,
            trim: true,
            style: { fontSize: '10px', colors: '#94a3b8' },
            formatter: props.report === 'saldo-bulanan' ? undefined : (value) => currency.value && typeof value === 'number' ? `${Math.round(value / 1000000)} jt` : value,
        },
    },
    yaxis: {
        labels: {
            maxWidth: 190,
            formatter: (value) => {
                if (props.report === 'saldo-bulanan' || typeof value === 'number') {
                    return currency.value ? `${Math.round(Number(value) / 1000000)} jt` : formatNumber(Math.round(Number(value)));
                }

                return value;
            },
        },
    },
    grid: { borderColor: '#e2e8f0', strokeDashArray: 4 },
    legend: { position: 'top', horizontalAlign: 'right', fontSize: '11px' },
    tooltip: { shared: true, intersect: false, y: { formatter: (value) => currency.value ? formatRupiah(value) : formatNumber(value) } },
}));

const sharePercentage = (value) => revenueTotal.value > 0 ? ((Number(value || 0) / revenueTotal.value) * 100).toFixed(1).replace('.', ',') : '0,0';

const applyFilter = async (refresh = false) => {
    loading.value = true;
    await nextTick();
    const params = new URLSearchParams({ from: fromDate.value, to: toDate.value });
    if (refresh) params.set('refresh', '1');
    window.location.assign(`${props.routes.show}?${params}`);
};
const localDate = (date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
const applyDayPreset = (days) => {
    const end = new Date();
    const start = new Date(end.getFullYear(), end.getMonth(), end.getDate() - days + 1);
    fromDate.value = localDate(start);
    toDate.value = localDate(end);
    applyFilter(false);
};
const applyCurrentMonthPreset = () => {
    const end = new Date();
    const start = new Date(end.getFullYear(), end.getMonth(), 1);
    fromDate.value = localDate(start);
    toDate.value = localDate(end);
    applyFilter(false);
};
const applyMonthPreset = (months) => {
    const end = new Date();
    const start = new Date(end.getFullYear(), end.getMonth() - months + 1, 1);
    fromDate.value = localDate(start);
    toDate.value = localDate(end);
    applyFilter(false);
};
</script>

<template>
    <div class="space-y-6">
        <section class="relative overflow-hidden rounded-3xl bg-gradient-to-r from-slate-900 via-teal-900 to-teal-700 p-7 text-white shadow-xl">
            <div class="relative z-10 max-w-3xl">
                <span class="rounded-full bg-white/15 px-3 py-1 text-[10px] font-black uppercase tracking-[.16em]">{{ isRevenueDashboard ? `${moduleLabel} · Non-BPJS` : moduleLabel }}</span>
                <h1 class="mt-4 text-3xl font-bold tracking-tight md:text-4xl">{{ title }}</h1>
                <p class="mt-2 text-sm text-white/80">
                    {{ isRevenueDashboard ? `Ringkasan pembayaran dan pendapatan selain BPJS periode ${from} sampai ${to}.` : `Ringkasan data keuangan dan tata usaha periode ${from} sampai ${to}.` }}
                </p>
                <p v-if="module === 'keuangan'" class="mt-2 text-xs font-semibold text-white/70">Laporan akuntansi memakai tahun {{ from.slice(0, 4) }} sebagai tahun buku.</p>
                <div class="mt-5 flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center gap-2 rounded-full bg-white/15 px-3 py-2 text-xs">
                        <i class="h-2 w-2 rounded-full" :class="connected ? 'bg-lime-300' : 'bg-rose-300'"></i>
                        {{ connected ? 'Sumber data terhubung' : 'Sumber data tidak tersedia' }}
                    </span>
                    <span v-if="isRevenueDashboard" class="inline-flex items-center rounded-full bg-emerald-400/20 px-3 py-2 text-xs font-semibold text-emerald-100">
                        Sumber: Pembayaran Selain BPJS
                    </span>
                </div>
            </div>
            <DocumentChartBarIcon class="absolute -bottom-8 right-8 h-48 w-48 text-white/10" />
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <div class="mb-3 flex flex-wrap gap-2">
                <button type="button" class="rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2 text-xs font-bold text-slate-600 hover:border-teal-400 hover:bg-teal-50 hover:text-teal-700 disabled:opacity-50" :disabled="loading" @click="applyDayPreset(1)">Hari Ini</button>
                <button type="button" class="rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2 text-xs font-bold text-slate-600 hover:border-teal-400 hover:bg-teal-50 hover:text-teal-700 disabled:opacity-50" :disabled="loading" @click="applyDayPreset(7)">Mingguan (7 Hari)</button>
                <button type="button" class="rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2 text-xs font-bold text-slate-600 hover:border-teal-400 hover:bg-teal-50 hover:text-teal-700 disabled:opacity-50" :disabled="loading" @click="applyCurrentMonthPreset">Bulan Ini (Minggu 1-4)</button>
                <button v-for="months in [3,6,9]" :key="months" type="button" class="rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2 text-xs font-bold text-slate-600 hover:border-teal-400 hover:bg-teal-50 hover:text-teal-700 disabled:opacity-50" :disabled="loading" @click="applyMonthPreset(months)">{{ months }} Bulan</button>
            </div>
            <div class="flex flex-col gap-4 lg:flex-row lg:items-end">
                <div class="min-w-48">
                    <p class="text-[10px] font-black uppercase tracking-wider text-teal-600">Filter Periode</p>
                    <strong class="text-sm text-slate-800">Pilih rentang laporan</strong>
                </div>
                <label class="grid flex-1 gap-1 text-[10px] font-bold text-slate-500">Dari<input v-model="fromDate" type="date" class="h-11 rounded-xl border border-slate-200 px-3"></label>
                <label class="grid flex-1 gap-1 text-[10px] font-bold text-slate-500">Sampai<input v-model="toDate" type="date" class="h-11 rounded-xl border border-slate-200 px-3"></label>
                <button class="inline-flex h-11 items-center justify-center gap-2 rounded-xl bg-teal-600 px-5 text-xs font-bold text-white disabled:opacity-60" :disabled="loading" @click="applyFilter(false)"><CalendarDaysIcon class="h-4 w-4" />{{ loading ? 'Memuat...' : 'Tampilkan' }}</button>
                <button class="inline-flex h-11 items-center justify-center gap-2 rounded-xl bg-slate-900 px-4 text-xs font-bold text-white disabled:opacity-60" :disabled="loading" @click="applyFilter(true)"><ArrowPathIcon class="h-4 w-4" :class="loading ? 'animate-spin' : ''" />Perbarui</button>
                <a v-if="routes.excel" :href="`${routes.excel}?from=${fromDate}&to=${toDate}`" class="inline-flex h-11 items-center justify-center gap-2 rounded-xl border border-slate-200 px-4 text-xs font-bold text-slate-600"><ArrowDownTrayIcon class="h-4 w-4" />Excel</a>
            </div>
        </section>

        <LoadingAlertBanner
            :visible="loading"
            :title="`Memuat Data ${title}`"
            :message="`Sedang mengambil data ${moduleLabel} periode ${fromDate} s/d ${toDate}...`"
            tone="teal"
        />

        <div v-if="!connected" class="rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-700">Sumber data belum tersedia. Laporan tidak menjalankan query.</div>

        <template v-else>
            <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <article v-for="([label, value], index) in summaryCards" :key="label" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <div class="flex items-start justify-between">
                        <span class="grid h-11 w-11 place-items-center rounded-xl text-white" :class="summaryTones[index % summaryTones.length]">
                            <component :is="isRevenueDashboard ? summaryIcons[index % summaryIcons.length] : (summaryCardFormat(label) === 'currency' ? BanknotesIcon : ChartBarIcon)" class="h-5 w-5" />
                        </span>
                        <small class="rounded-full bg-slate-100 px-2 py-1 text-[9px] font-bold text-slate-500">{{ from }} — {{ to }}</small>
                    </div>
                    <p class="mt-4 text-[10px] font-black uppercase tracking-wide text-slate-400">{{ label }}</p>
                    <strong class="mt-1 block text-2xl text-slate-900">{{ formatSummaryValue(label, value) }}</strong>
                    <small v-if="isRevenueDashboard && revenueTotal > 0 && /Rawat (Jalan|Inap)/i.test(label)" class="mt-1 block text-[11px] font-semibold text-teal-600">
                        {{ sharePercentage(value) }}% dari total pendapatan Non-BPJS
                    </small>
                </article>
            </section>

            <template v-if="isRevenueDashboard">
                <section class="grid gap-6 xl:grid-cols-[1.35fr_.65fr]">
                    <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-4">
                            <div>
                                <p class="text-[10px] font-black uppercase tracking-wider text-teal-600">Tren Pendapatan</p>
                                <h2 class="mt-1 text-xl font-bold text-slate-900">{{ trendSection?.title || 'Tren Pendapatan Non-BPJS' }}</h2>
                                <p class="mt-1 text-xs text-slate-400">Pergerakan pendapatan Rawat Jalan, Rawat Inap, dan total pembayaran selain BPJS.</p>
                            </div>
                            <div v-if="canGroupTrendByWeek" class="inline-flex rounded-xl bg-slate-100 p-1">
                                <button type="button" class="rounded-lg px-3 py-1.5 text-xs font-bold transition" :class="trendGrouping === 'weeks' ? 'bg-white text-teal-700 shadow-xs' : 'text-slate-500'" @click="trendGrouping = 'weeks'">Minggu 1-4</button>
                                <button type="button" class="rounded-lg px-3 py-1.5 text-xs font-bold transition" :class="trendGrouping === 'days' ? 'bg-white text-teal-700 shadow-xs' : 'text-slate-500'" @click="trendGrouping = 'days'">Per Hari</button>
                            </div>
                        </div>
                        <div v-if="loading" class="mt-5 h-80 animate-pulse rounded-xl bg-slate-100"></div>
                        <VueApexCharts v-else-if="trendRows.length" class="mt-5" type="area" height="350" :options="trendOptions" :series="trendSeries" />
                        <div v-else class="grid h-72 place-items-center text-sm text-slate-400">Belum ada data tren pendapatan Non-BPJS pada periode ini.</div>
                    </article>

                    <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                        <div class="border-b border-slate-100 pb-4">
                            <p class="text-[10px] font-black uppercase tracking-wider text-indigo-600">Komposisi Pembayaran</p>
                            <h2 class="mt-1 text-xl font-bold text-slate-900">Proporsi Per Cara Bayar</h2>
                            <p class="mt-1 text-xs text-slate-400">Kontribusi masing-masing cara bayar selain BPJS.</p>
                        </div>
                        <div v-if="loading" class="mt-5 h-80 animate-pulse rounded-xl bg-slate-100"></div>
                        <VueApexCharts v-else-if="chartRows.length" class="mt-5" type="donut" height="350" :options="donutOptions" :series="donutSeries" />
                        <div v-else class="grid h-72 place-items-center text-sm text-slate-400">Belum ada data komposisi pembayaran.</div>
                    </article>
                </section>

                <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <header class="flex flex-col gap-3 border-b border-slate-100 p-5 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <p class="text-[10px] font-black uppercase tracking-wider text-teal-600">Perbandingan Layanan & Peringkat</p>
                            <h2 class="mt-1 text-xl font-bold text-slate-900">{{ primarySection.title }}</h2>
                            <p class="mt-1 text-xs text-slate-400">Perbandingan Rawat Jalan vs Rawat Inap serta kontribusi tiap cara bayar selain BPJS.</p>
                        </div>
                        <div class="inline-flex items-center self-start rounded-xl bg-slate-100 p-1 sm:self-center" role="group" aria-label="Urutan data grafik">
                            <button type="button" class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-bold transition" :class="sortDirection === 'desc' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500'" @click="sortDirection = 'desc'"><BarsArrowDownIcon class="h-3.5 w-3.5" />DESC</button>
                            <button type="button" class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-bold transition" :class="sortDirection === 'asc' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500'" @click="sortDirection = 'asc'"><BarsArrowUpIcon class="h-3.5 w-3.5" />ASC</button>
                        </div>
                    </header>
                    <div v-if="loading" class="m-5 h-80 animate-pulse rounded-xl bg-slate-100"></div>
                    <div v-else-if="chartRows.length" class="grid lg:grid-cols-[1.15fr_.85fr]">
                        <div class="min-w-0 border-b border-slate-100 p-4 lg:border-b-0 lg:border-r">
                            <VueApexCharts type="bar" :height="Math.min(640, Math.max(320, chartRows.length * 46))" :options="barOptions" :series="barSeries" />
                        </div>
                        <div class="max-h-[580px] divide-y divide-slate-100 overflow-auto">
                            <article v-for="(row, index) in chartRows" :key="row.kode || row.cara_bayar || index" class="grid grid-cols-[30px_minmax(0,1fr)_auto] items-center gap-3 px-4 py-3">
                                <span class="grid h-7 w-7 place-items-center rounded-lg bg-teal-600 text-[10px] font-black text-white">{{ index + 1 }}</span>
                                <div class="min-w-0">
                                    <strong class="block truncate text-xs text-slate-800" :title="row.cara_bayar">{{ row.cara_bayar }}</strong>
                                    <p class="mt-0.5 text-[10px] text-slate-400">{{ formatNumber(row.transaksi || 0) }} transaksi · {{ sharePercentage(row.total) }}%</p>
                                    <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-slate-100">
                                        <i class="block h-full rounded-full bg-gradient-to-r from-teal-500 to-emerald-400" :style="{ width: `${Math.max(3, Number(row.total || 0) / maxMethodTotal * 100)}%` }"></i>
                                    </div>
                                </div>
                                <b class="text-xs text-slate-900">{{ formatRupiah(row.total) }}</b>
                            </article>
                        </div>
                    </div>
                    <div v-else class="grid h-72 place-items-center text-sm text-slate-400">Tidak ada data pendapatan Non-BPJS pada periode ini.</div>
                </section>
            </template>

            <section v-else class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex flex-col gap-3 border-b border-slate-100 pb-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <p class="text-[10px] font-black uppercase tracking-wider text-teal-600">Visualisasi</p>
                        <h2 class="mt-1 text-xl font-bold text-slate-900">{{ title }}</h2>
                        <p class="mt-1 text-[10px] text-slate-400">Menampilkan maksimal 20 kategori terbesar agar grafik tetap presisi.</p>
                    </div>
                    <div class="inline-flex items-center self-start rounded-xl bg-slate-100 p-1 sm:self-center" role="group" aria-label="Urutan data grafik">
                        <button type="button" class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-bold transition" :class="sortDirection === 'desc' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500'" @click="sortDirection = 'desc'"><BarsArrowDownIcon class="h-3.5 w-3.5" />DESC</button>
                        <button type="button" class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-bold transition" :class="sortDirection === 'asc' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500'" @click="sortDirection = 'asc'"><BarsArrowUpIcon class="h-3.5 w-3.5" />ASC</button>
                    </div>
                </div>
                <div v-if="loading" class="mt-5 h-80 animate-pulse rounded-xl bg-slate-100"></div>
                <VueApexCharts v-else-if="chartRows.length" class="mt-5" type="bar" :height="Math.min(900, Math.max(340, chartRows.length * 42))" :options="barOptions" :series="barSeries" />
                <div v-else class="grid h-72 place-items-center text-sm text-slate-400">Tidak ada data untuk divisualisasikan.</div>
            </section>

            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="flex flex-col gap-3 border-b border-slate-100 p-5 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <p class="text-[10px] font-black uppercase tracking-wider text-teal-600">Rincian Data</p>
                        <h2 class="mt-1 text-xl font-bold text-slate-900">{{ isRevenueDashboard ? 'Rincian Pembayaran & Pendapatan Non-BPJS' : 'Seluruh Data' }}</h2>
                    </div>
                    <label class="flex items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 px-3">
                        <MagnifyingGlassIcon class="h-4 w-4 text-slate-400" />
                        <input v-model="search" class="h-10 w-56 bg-transparent text-xs outline-none" :placeholder="isRevenueDashboard ? 'Cari cara bayar...' : 'Cari rekening/kategori...'">
                    </label>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[780px] border-collapse text-left text-xs">
                        <thead>
                            <tr class="bg-slate-50">
                                <th class="px-4 py-3 text-slate-500">No.</th>
                                <th v-for="(label, key) in columns" :key="key" class="px-4 py-3 text-slate-500">{{ label }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(row, index) in visibleRows" :key="`${row._section}-${index}`" class="border-t border-slate-100 hover:bg-teal-50/40">
                                <td class="px-4 py-3 text-slate-400">{{ (page - 1) * perPage + index + 1 }}</td>
                                <td v-for="(_label, key) in columns" :key="key" class="px-4 py-3" :class="formats[key] ? 'text-right font-semibold text-slate-700' : 'text-slate-600'">
                                    {{ formats[key] === 'currency' ? formatRupiah(row[key]) : formats[key] === 'number' ? formatNumber(row[key]) : row[key] }}
                                </td>
                            </tr>
                            <tr v-if="!visibleRows.length">
                                <td :colspan="Object.keys(columns).length + 1" class="px-4 py-16 text-center text-slate-400">Tidak ada data yang cocok.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <nav v-if="totalPages > 1" class="flex items-center justify-center gap-2 border-t border-slate-100 p-4">
                    <button class="grid h-9 w-9 place-items-center rounded-lg border border-slate-200 disabled:opacity-30" :disabled="page === 1" @click="page--"><ChevronLeftIcon class="h-4 w-4" /></button>
                    <span class="text-xs font-bold text-slate-500">Halaman {{ page }} dari {{ totalPages }}</span>
                    <button class="grid h-9 w-9 place-items-center rounded-lg border border-slate-200 disabled:opacity-30" :disabled="page === totalPages" @click="page++"><ChevronRightIcon class="h-4 w-4" /></button>
                </nav>
            </section>
        </template>
    </div>
</template>
