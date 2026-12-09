<script setup>
import { computed, defineAsyncComponent, nextTick, ref, watch } from 'vue';
import {
    ArchiveBoxIcon,
    ArrowDownTrayIcon,
    ArrowPathIcon,
    BarsArrowDownIcon,
    BarsArrowUpIcon,
    BeakerIcon,
    CalendarDaysIcon,
    ChevronLeftIcon,
    ChevronRightIcon,
    ClockIcon,
    MagnifyingGlassIcon,
    QueueListIcon,
    Squares2X2Icon,
} from '@heroicons/vue/24/outline';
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
const selectedSection = ref(0);
const sortDirection = ref('desc');
const loading = ref(false);
const detailSearch = ref('');
const detailUnitFilter = ref('');
const detailStatusFilter = ref('all');
const detailPage = ref(1);
const detailPerPage = 15;

const section = computed(() => props.sections?.[selectedSection.value] || { columns: {}, formats: {}, rows: [], chartKeys: [] });

const hasQueueAndDuration = computed(() => props.module === 'mutu'
    && Object.prototype.hasOwnProperty.call(section.value.columns || {}, 'jumlah_antrian')
    && Object.prototype.hasOwnProperty.call(section.value.columns || {}, 'rata_rata'));

const isMedicineByUnit = computed(() => ['obat-per-poli', 'obat-per-dokter'].includes(props.report));
const isStockReport = computed(() => props.report === 'sisa-stok');
const isStockRecapSection = computed(() => isStockReport.value
    && Object.prototype.hasOwnProperty.call(section.value.columns || {}, 'stok')
    && Object.prototype.hasOwnProperty.call(section.value.columns || {}, 'nilai_aset')
    && !Object.prototype.hasOwnProperty.call(section.value.columns || {}, 'kode_brng'));
const isStockDetailSection = computed(() => isStockReport.value
    && Object.prototype.hasOwnProperty.call(section.value.columns || {}, 'kode_brng'));
const isEmergencyStock = computed(() => props.report === 'darurat-stok'
    && Object.prototype.hasOwnProperty.call(section.value.columns || {}, 'saat_ini')
    && Object.prototype.hasOwnProperty.call(section.value.columns || {}, 'minimal'));
const isExpiredReport = computed(() => props.report === 'kedaluwarsa'
    && Object.prototype.hasOwnProperty.call(section.value.columns || {}, 'tgl_kadaluarsa'));
const isMedicineUsageWithQtyAndValue = computed(() => props.report === 'pemberian-obat'
    && Object.prototype.hasOwnProperty.call(section.value.columns || {}, 'jumlah')
    && Object.prototype.hasOwnProperty.call(section.value.columns || {}, 'total'));
const isMedicineUsageValueSection = computed(() => isMedicineUsageWithQtyAndValue.value
    && /nilai/i.test(String(section.value.title || '')));

const rowLabel = (row) => {
    if (isExpiredReport.value && (row.kode_brng || row.nama_brng)) {
        return [row.kode_brng, row.nama_brng].filter(Boolean).join(' - ');
    }
    if (isMedicineByUnit.value && row.unit && row.nama_brng) {
        return `${row.unit} · ${row.nama_brng}`;
    }
    if (isStockDetailSection.value && row.nama_brng && row.lokasi) {
        return `${row.nama_brng} (${row.lokasi})`;
    }
    return String(row[section.value.categoryKey] ?? row.nama_brng ?? row.lokasi ?? '-');
};

const primarySortValue = (row) => {
    if (hasQueueAndDuration.value) return Number(row.jumlah_antrian || 0);
    if (isEmergencyStock.value) return Number(row.kekurangan ?? Math.max(0, Number(row.minimal || 0) - Number(row.saat_ini || 0)));
    if (isExpiredReport.value) return Number(row.sisa ?? 0);
    if (isStockReport.value) return Number(row.nilai_aset ?? row.stok ?? 0);
    if (isMedicineUsageValueSection.value) return Number(row.total || 0);
    if (isMedicineUsageWithQtyAndValue.value || isMedicineByUnit.value) return Number(row.jumlah || 0);
    const key = section.value.chartKeys?.[0];
    if (key && row[key] !== undefined) return Number(row[key] || 0);
    return Number(row.total ?? row.nilai_aset ?? row.stok ?? row.jumlah ?? row.sisa ?? 0);
};

const sortedAllRows = computed(() => {
    const list = [...(section.value.rows || [])];
    const dir = sortDirection.value === 'asc' ? 1 : -1;

    return list.sort((a, b) => {
        const diff = (primarySortValue(a) - primarySortValue(b)) * dir;
        if (diff !== 0) return diff;
        if (isEmergencyStock.value) {
            return (Number(a.saat_ini || 0) - Number(b.saat_ini || 0)) * (sortDirection.value === 'desc' ? 1 : -1);
        }
        return rowLabel(a).localeCompare(rowLabel(b), 'id');
    });
});

const chartRows = computed(() => sortedAllRows.value.slice(0, 20));
const monthLabels = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
const chartLabels = computed(() => section.value.monthly ? monthLabels : chartRows.value.map(rowLabel));

const formatNumber = (value) => Number(value || 0).toLocaleString('id-ID', { maximumFractionDigits: 2 });
const formatRupiah = (value) => `Rp ${Number(value || 0).toLocaleString('id-ID')}`;
const formatDuration = (value) => `${Number(value || 0).toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 2 })} menit`;
const formatValue = (value, key = '') => {
    const fmt = section.value.formats?.[key];
    if (fmt === 'currency') return formatRupiah(value);
    if (fmt === 'duration') return formatDuration(value);
    return formatNumber(value);
};

const currency = computed(() => {
    const keys = section.value.chartKeys || [];
    if (keys.length === 1) return section.value.formats?.[keys[0]] === 'currency';
    return Object.values(section.value.formats || {}).includes('currency');
});

const summaryCardFormat = (label) => {
    if (props.summaryFormats?.[label]) return props.summaryFormats[label];
    if (/menit|waktu/i.test(label)) return 'duration';
    if (/biaya|estimasi|nilai|pendapatan|penerimaan|^total$/i.test(label)) return 'currency';
    if (/jumlah|antrian|pasien|selesai|dilayani|stok|kuantitas|keluar|item|depo|lokasi|batch|kekurangan|habis|minimal/i.test(label)) return 'number';
    return currency.value ? 'currency' : 'number';
};

const formatSummaryValue = (label, value) => {
    const fmt = summaryCardFormat(label);
    if (fmt === 'currency') return formatRupiah(value);
    if (fmt === 'duration') return formatDuration(value);
    return formatNumber(value);
};

const summaryIconFor = (label) => {
    if (/antrian/i.test(label)) return QueueListIcon;
    if (/waktu|menit/i.test(label)) return ClockIcon;
    return Squares2X2Icon;
};

const baseChartConfig = {
    toolbar: { show: false },
    zoom: { enabled: false },
    fontFamily: 'inherit',
    foreColor: '#64748b',
    animations: { enabled: true, speed: 240, dynamicAnimation: { enabled: false } },
};

const chartSeries = computed(() => {
    if (section.value.monthly) {
        return chartRows.value.slice(0, 8).map((row) => ({
            name: rowLabel(row),
            data: section.value.chartKeys.map((key) => Number(row[key] || 0)),
        }));
    }
    return section.value.chartKeys.map((key) => ({
        name: section.value.columns[key] || key,
        data: chartRows.value.map((row) => Number(row[key] || 0)),
    }));
});

const formatKey = (options) => section.value.chartKeys[section.value.monthly ? options.dataPointIndex : options.seriesIndex];

const chartOptions = computed(() => ({
    chart: baseChartConfig,
    colors: isEmergencyStock.value
        ? ['#e11d48', '#0284c7']
        : ['#0284c7', '#06b6d4', '#6366f1', '#f59e0b', '#f43f5e', '#84cc16', '#a855f7', '#14b8a6'],
    stroke: { curve: 'smooth', width: section.value.monthly ? 3 : 0 },
    markers: { size: section.value.monthly ? 4 : 0, hover: { size: 6 } },
    dataLabels: {
        enabled: true,
        offsetY: section.value.monthly ? -7 : 0,
        formatter: (value, options) => {
            if (isMedicineUsageWithQtyAndValue.value && !isMedicineUsageValueSection.value) {
                return `${formatNumber(value)} keluar`;
            }
            return formatValue(value, formatKey(options));
        },
        style: { fontSize: '9px', fontWeight: 700 },
        background: { enabled: section.value.monthly, borderRadius: 4, padding: 3, opacity: 0.86, borderWidth: 0 },
    },
    plotOptions: { bar: { horizontal: true, borderRadius: 5, barHeight: isEmergencyStock.value ? '72%' : '64%' } },
    xaxis: section.value.monthly
        ? { categories: chartLabels.value, labels: { rotate: -35, trim: true, hideOverlappingLabels: true, style: { colors: '#94a3b8', fontSize: '10px' } } }
        : { categories: chartLabels.value, min: 0, labels: { formatter: (value) => currency.value ? `${Math.round(value / 1000000)} jt` : Math.round(value).toLocaleString('id-ID') } },
    yaxis: section.value.monthly
        ? { min: 0, forceNiceScale: true, labels: { formatter: (value) => currency.value ? `${Math.round(value / 1000000)} jt` : Math.round(value).toLocaleString('id-ID') } }
        : { labels: { maxWidth: 220 } },
    grid: { borderColor: '#e2e8f0', strokeDashArray: 4, padding: { top: section.value.monthly ? 18 : 0 } },
    legend: { position: 'top', horizontalAlign: 'right', fontSize: '10px' },
    tooltip: {
        shared: section.value.monthly || isEmergencyStock.value,
        intersect: false,
        y: {
            formatter: (value, options) => {
                const row = chartRows.value[options.dataPointIndex];
                if (isMedicineUsageWithQtyAndValue.value && row) {
                    return `${formatNumber(row.jumlah)} keluar · ${formatRupiah(row.total)}`;
                }
                if (isMedicineByUnit.value && row) {
                    return `${formatNumber(row.jumlah)} keluar (${row.satuan || 'unit'}) · ${formatRupiah(row.total)}`;
                }
                if (isStockDetailSection.value && row) {
                    return `${formatRupiah(row.nilai_aset)} · ${formatNumber(row.stok)} ${row.satuan || 'unit'}`;
                }
                if (isExpiredReport.value && row) {
                    return `Sisa ${formatNumber(row.sisa)} ${row.satuan || 'unit'} · Exp ${row.tgl_kadaluarsa || '-'} (${formatNumber(row.sisa_hari)} hari) · Batch ${row.no_batch || '-'}`;
                }
                return formatValue(value, formatKey(options));
            },
        },
    },
}));

// Dual charts for Mutu (Queue + Service Time)
const queueSeries = computed(() => [{ name: 'Jumlah Antrian', data: chartRows.value.map((row) => Number(row.jumlah_antrian || 0)) }]);
const durationSeries = computed(() => [{ name: 'Rata-rata Waktu Dilayani (Menit)', data: chartRows.value.map((row) => Number(Number(row.rata_rata || 0).toFixed(2))) }]);
const queueChartOptions = computed(() => ({
    chart: baseChartConfig,
    colors: ['#7c3aed'],
    plotOptions: { bar: { horizontal: true, borderRadius: 5, barHeight: '62%' } },
    dataLabels: { enabled: true, formatter: (value) => `${formatNumber(value)}`, style: { fontSize: '10px', fontWeight: 700 } },
    xaxis: { categories: chartLabels.value, min: 0, labels: { formatter: (value) => Math.round(value).toLocaleString('id-ID') } },
    yaxis: { labels: { maxWidth: 200 } },
    grid: { borderColor: '#e2e8f0', strokeDashArray: 4 },
    tooltip: { y: { formatter: (value) => `${formatNumber(value)} antrian` } },
}));
const durationChartOptions = computed(() => ({
    chart: baseChartConfig,
    colors: ['#db2777'],
    plotOptions: { bar: { horizontal: true, borderRadius: 5, barHeight: '62%' } },
    dataLabels: { enabled: true, formatter: (value) => formatDuration(value), style: { fontSize: '10px', fontWeight: 700 } },
    xaxis: { categories: chartLabels.value, min: 0, labels: { formatter: (value) => `${Number(value).toLocaleString('id-ID')} mnt` } },
    yaxis: { labels: { maxWidth: 200 } },
    grid: { borderColor: '#e2e8f0', strokeDashArray: 4 },
    tooltip: { y: { formatter: (value) => formatDuration(value) } },
}));

// Dual charts for Sisa Stok Recap (Nilai Aset + Total Stok per Depo/Jenis/Kategori/Golongan)
const stockValueSeries = computed(() => [{ name: 'Nilai Aset (Rp)', data: chartRows.value.map((row) => Number(row.nilai_aset || 0)) }]);
const stockQtySeries = computed(() => [{ name: 'Total Stok', data: chartRows.value.map((row) => Number(row.stok || 0)) }]);
const stockValueOptions = computed(() => ({
    chart: baseChartConfig,
    colors: ['#0d9488'],
    plotOptions: { bar: { horizontal: true, borderRadius: 5, barHeight: '62%' } },
    dataLabels: { enabled: true, formatter: (value) => formatRupiah(value), style: { fontSize: '9px', fontWeight: 700 } },
    xaxis: { categories: chartLabels.value, min: 0, labels: { formatter: (value) => `${Math.round(value / 1000000)} jt` } },
    yaxis: { labels: { maxWidth: 210 } },
    grid: { borderColor: '#e2e8f0', strokeDashArray: 4 },
    tooltip: {
        y: {
            formatter: (_value, options) => {
                const row = chartRows.value[options.dataPointIndex];
                return row ? `${formatRupiah(row.nilai_aset)} · ${formatNumber(row.stok)} stok (${formatNumber(row.jumlah_item)} item)` : '';
            },
        },
    },
}));
const stockQtyOptions = computed(() => ({
    chart: baseChartConfig,
    colors: ['#0284c7'],
    plotOptions: { bar: { horizontal: true, borderRadius: 5, barHeight: '62%' } },
    dataLabels: { enabled: true, formatter: (value) => `${formatNumber(value)}`, style: { fontSize: '9px', fontWeight: 700 } },
    xaxis: { categories: chartLabels.value, min: 0, labels: { formatter: (value) => Math.round(value).toLocaleString('id-ID') } },
    yaxis: { labels: { maxWidth: 210 } },
    grid: { borderColor: '#e2e8f0', strokeDashArray: 4 },
    tooltip: {
        y: {
            formatter: (_value, options) => {
                const row = chartRows.value[options.dataPointIndex];
                return row ? `${formatNumber(row.stok)} stok (${formatNumber(row.jumlah_item)} item) · ${formatRupiah(row.nilai_aset)}` : '';
            },
        },
    },
}));

// Dual charts for Pemberian Obat value sections (always display Jumlah Obat Keluar + Total Nilai)
const usageQtySeries = computed(() => [{ name: 'Jumlah Obat Keluar', data: chartRows.value.map((row) => Number(row.jumlah || 0)) }]);
const usageValueSeries = computed(() => [{ name: 'Total Nilai (Rp)', data: chartRows.value.map((row) => Number(row.total || 0)) }]);
const usageQtyOptions = computed(() => ({
    chart: baseChartConfig,
    colors: ['#0284c7'],
    plotOptions: { bar: { horizontal: true, borderRadius: 5, barHeight: '62%' } },
    dataLabels: { enabled: true, formatter: (value) => `${formatNumber(value)} keluar`, style: { fontSize: '9px', fontWeight: 700 } },
    xaxis: { categories: chartLabels.value, min: 0, labels: { formatter: (value) => Math.round(value).toLocaleString('id-ID') } },
    yaxis: { labels: { maxWidth: 210 } },
    grid: { borderColor: '#e2e8f0', strokeDashArray: 4 },
    tooltip: {
        y: {
            formatter: (_value, options) => {
                const row = chartRows.value[options.dataPointIndex];
                return row ? `${formatNumber(row.jumlah)} obat keluar · ${formatRupiah(row.total)}` : '';
            },
        },
    },
}));
const usageValueOptions = computed(() => ({
    chart: baseChartConfig,
    colors: ['#0d9488'],
    plotOptions: { bar: { horizontal: true, borderRadius: 5, barHeight: '62%' } },
    dataLabels: {
        enabled: true,
        formatter: (_value, options) => {
            const row = chartRows.value[options.dataPointIndex];
            return row ? `${formatRupiah(row.total)} (${formatNumber(row.jumlah)} keluar)` : '';
        },
        style: { fontSize: '9px', fontWeight: 700 },
    },
    xaxis: { categories: chartLabels.value, min: 0, labels: { formatter: (value) => `${Math.round(value / 1000000)} jt` } },
    yaxis: { labels: { maxWidth: 210 } },
    grid: { borderColor: '#e2e8f0', strokeDashArray: 4 },
    tooltip: {
        y: {
            formatter: (_value, options) => {
                const row = chartRows.value[options.dataPointIndex];
                return row ? `${formatRupiah(row.total)} · ${formatNumber(row.jumlah)} obat keluar` : '';
            },
        },
    },
}));

// Detail table for Obat per Poli, Obat per Dokter, Darurat Stok, Kedaluwarsa 3 Bulan, and Rincian Sisa Stok
const showDetailTable = computed(() => isMedicineByUnit.value || isEmergencyStock.value || isStockDetailSection.value || isExpiredReport.value);
const unitFilterOptions = computed(() => {
    if (isMedicineByUnit.value) {
        return [...new Set((section.value.rows || []).map((row) => String(row.unit || '')).filter(Boolean))].sort((a, b) => a.localeCompare(b, 'id'));
    }
    if (isStockDetailSection.value || isExpiredReport.value) {
        return [...new Set((section.value.rows || []).map((row) => String(row.lokasi || '')).filter(Boolean))].sort((a, b) => a.localeCompare(b, 'id'));
    }
    return [];
});

const filteredDetailRows = computed(() => {
    const query = detailSearch.value.trim().toLowerCase();

    return sortedAllRows.value.filter((row) => {
        if (detailUnitFilter.value) {
            const field = isStockDetailSection.value || isExpiredReport.value ? row.lokasi : row.unit;
            if (String(field || '') !== detailUnitFilter.value) return false;
        }
        if (isEmergencyStock.value && detailStatusFilter.value !== 'all') {
            if (String(row.status_stok || '') !== detailStatusFilter.value) return false;
        }
        if (!query) return true;
        return Object.values(row).some((value) => String(value ?? '').toLowerCase().includes(query));
    });
});

const detailTotalPages = computed(() => Math.max(1, Math.ceil(filteredDetailRows.value.length / detailPerPage)));
const paginatedDetailRows = computed(() => filteredDetailRows.value.slice((detailPage.value - 1) * detailPerPage, detailPage.value * detailPerPage));
const detailQtySum = computed(() => filteredDetailRows.value.reduce((sum, row) => sum + Number(row.jumlah ?? row.stok ?? row.sisa ?? row.saat_ini ?? 0), 0));
const detailValueSum = computed(() => filteredDetailRows.value.reduce((sum, row) => sum + Number(row.total ?? row.nilai_aset ?? row.kekurangan ?? 0), 0));

const expiryBadgeTone = (days) => {
    const value = Number(days ?? 0);
    if (value <= 30) return 'bg-rose-100 text-rose-700';
    if (value <= 60) return 'bg-amber-100 text-amber-800';
    return 'bg-sky-100 text-sky-700';
};

watch([selectedSection, detailSearch, detailUnitFilter, detailStatusFilter, sortDirection], () => {
    detailPage.value = 1;
});
watch(selectedSection, () => {
    detailUnitFilter.value = '';
    detailStatusFilter.value = 'all';
    detailSearch.value = '';
});

const summaryCards = computed(() => Object.entries(props.summary || {}));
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
const selectSection = (index) => { selectedSection.value = index; };
const rowTotal = (row) => primarySortValue(row);
const maximum = computed(() => Math.max(1, ...chartRows.value.map(rowTotal)));

const stockStatusTone = (status) => {
    if (status === 'Stok Habis') return 'bg-rose-100 text-rose-700';
    if (status === 'Di Bawah Minimal') return 'bg-amber-100 text-amber-800';
    return 'bg-slate-100 text-slate-600';
};
</script>

<template>
    <div class="space-y-6">
        <section class="relative overflow-hidden rounded-3xl p-7 text-white shadow-xl" :class="module === 'mutu' ? 'bg-gradient-to-r from-violet-800 via-purple-700 to-fuchsia-600' : 'bg-gradient-to-r from-sky-700 via-cyan-600 to-teal-500'">
            <div class="relative z-10">
                <span class="rounded-full bg-white/15 px-3 py-1 text-[10px] font-black uppercase tracking-[.16em]">{{ moduleLabel }}</span>
                <h1 class="mt-4 text-3xl font-bold tracking-tight md:text-4xl">{{ title }}</h1>
                <p class="mt-2 text-sm text-white/80">{{ module === 'mutu' ? 'Monitoring kendali mutu, rekap antrian, dan rata-rata waktu dilayani' : 'Analitik penunjang' }} periode {{ from }} sampai {{ to }}.</p>
                <span class="mt-5 inline-flex items-center gap-2 rounded-full bg-white/15 px-3 py-2 text-xs">
                    <i class="h-2 w-2 rounded-full" :class="connected ? 'bg-lime-300' : 'bg-rose-200'"></i>
                    {{ connected ? 'Sumber data terhubung' : 'Sumber data tidak tersedia' }}
                </span>
            </div>
            <BeakerIcon v-if="module === 'pelayanan'" class="absolute -bottom-8 right-8 h-48 w-48 text-white/10" />
            <Squares2X2Icon v-else-if="module === 'mutu'" class="absolute -bottom-8 right-8 h-48 w-48 text-white/10" />
            <ArchiveBoxIcon v-else class="absolute -bottom-8 right-8 h-48 w-48 text-white/10" />
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <div class="mb-3 flex flex-wrap gap-2">
                <button type="button" class="rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2 text-xs font-bold text-slate-600 hover:border-sky-400 hover:bg-sky-50 hover:text-sky-700 disabled:opacity-50" :disabled="loading" @click="applyDayPreset(1)">Hari Ini</button>
                <button type="button" class="rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2 text-xs font-bold text-slate-600 hover:border-sky-400 hover:bg-sky-50 hover:text-sky-700 disabled:opacity-50" :disabled="loading" @click="applyDayPreset(7)">Mingguan (7 Hari)</button>
                <button type="button" class="rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2 text-xs font-bold text-slate-600 hover:border-sky-400 hover:bg-sky-50 hover:text-sky-700 disabled:opacity-50" :disabled="loading" @click="applyCurrentMonthPreset">Bulan Ini</button>
                <button v-for="months in [3,6,9]" :key="months" type="button" class="rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2 text-xs font-bold text-slate-600 hover:border-sky-400 hover:bg-sky-50 hover:text-sky-700 disabled:opacity-50" :disabled="loading" @click="applyMonthPreset(months)">{{ months }} Bulan</button>
            </div>
            <div class="flex flex-col gap-4 lg:flex-row lg:items-end">
                <div class="min-w-48">
                    <p class="text-[10px] font-black uppercase tracking-wider" :class="module === 'mutu' ? 'text-purple-600' : 'text-sky-600'">Filter Periode</p>
                    <strong class="text-sm text-slate-800">Pilih rentang analitik</strong>
                </div>
                <label class="grid flex-1 gap-1 text-[10px] font-bold text-slate-500">Dari<input v-model="fromDate" type="date" class="h-11 rounded-xl border border-slate-200 px-3"></label>
                <label class="grid flex-1 gap-1 text-[10px] font-bold text-slate-500">Sampai<input v-model="toDate" type="date" class="h-11 rounded-xl border border-slate-200 px-3"></label>
                <button class="inline-flex h-11 items-center justify-center gap-2 rounded-xl px-5 text-xs font-bold text-white disabled:opacity-60" :disabled="loading" :class="module === 'mutu' ? 'bg-purple-600' : 'bg-sky-600'" @click="applyFilter(false)"><CalendarDaysIcon class="h-4 w-4" />{{ loading ? 'Memuat...' : 'Tampilkan' }}</button>
                <button class="inline-flex h-11 items-center justify-center gap-2 rounded-xl bg-slate-900 px-4 text-xs font-bold text-white disabled:opacity-60" :disabled="loading" @click="applyFilter(true)"><ArrowPathIcon class="h-4 w-4" :class="loading ? 'animate-spin' : ''" />Perbarui</button>
                <a v-if="routes.excel" :href="`${routes.excel}?from=${fromDate}&to=${toDate}`" class="inline-flex h-11 items-center justify-center gap-2 rounded-xl border border-slate-200 px-4 text-xs font-bold text-slate-600"><ArrowDownTrayIcon class="h-4 w-4" />Excel</a>
            </div>
        </section>

        <LoadingAlertBanner
            :visible="loading"
            :title="`Memuat Data ${title}`"
            :message="`Sedang mengambil laporan ${moduleLabel} periode ${fromDate} s/d ${toDate}...`"
            :tone="module === 'mutu' ? 'purple' : 'sky'"
        />

        <div v-if="!connected" class="rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-700">Sumber data belum tersedia.</div>

        <template v-else>
            <section class="grid gap-4 sm:grid-cols-2" :class="summaryCards.length >= 4 ? 'xl:grid-cols-4' : 'xl:grid-cols-3'">
                <article v-for="([label, value], index) in summaryCards" :key="label" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <span class="grid h-11 w-11 place-items-center rounded-xl text-white" :class="module === 'mutu' ? (index === 0 ? 'bg-violet-600' : index === 1 ? 'bg-fuchsia-600' : 'bg-indigo-600') : (index % 2 ? 'bg-cyan-500' : 'bg-sky-600')">
                        <component :is="summaryIconFor(label)" class="h-5 w-5" />
                    </span>
                    <p class="mt-4 text-[10px] font-black uppercase tracking-wide text-slate-400">{{ label }}</p>
                    <strong class="mt-1 block text-2xl text-slate-900">{{ formatSummaryValue(label, value) }}</strong>
                </article>
            </section>

            <section v-if="sections.length > 1" class="flex flex-wrap gap-2 rounded-2xl border border-slate-200 bg-white p-3 shadow-sm">
                <button
                    v-for="(item, index) in sections"
                    :key="item.title"
                    class="rounded-xl px-4 py-2 text-xs font-bold"
                    :class="selectedSection === index ? (module === 'mutu' ? 'bg-purple-600 text-white shadow' : 'bg-sky-600 text-white shadow') : 'bg-slate-100 text-slate-500'"
                    @click="selectSection(index)"
                >
                    {{ item.title }}
                </button>
            </section>

            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <header class="flex flex-col gap-3 border-b border-slate-100 p-5 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <p class="text-[10px] font-black uppercase tracking-wider" :class="module === 'mutu' ? 'text-purple-600' : 'text-sky-600'">
                            {{ hasQueueAndDuration ? 'Grafik Rekap Antrian & Rata-rata Waktu Dilayani' : isStockRecapSection ? 'Rekap Sisa Stok & Nilai Aset' : isEmergencyStock ? 'Perbandingan Stok Saat Ini vs Batas Minimal' : 'Grafik & Daftar Data' }}
                        </p>
                        <h2 class="mt-1 text-xl font-bold text-slate-900">{{ section.title }}</h2>
                        <p class="mt-1 text-[10px] text-slate-400">
                            {{ hasQueueAndDuration ? 'Perbandingan jumlah antrian dan rata-rata durasi pelayanan dalam menit.' : isEmergencyStock ? 'Menampilkan stok saat ini dibandingkan dengan batas stok minimal setiap barang.' : isMedicineUsageWithQtyAndValue ? 'Menampilkan jumlah obat keluar beserta nilai pemberian pada setiap grafik.' : 'Klik tab di atas untuk mengganti kelompok data.' }}
                        </p>
                    </div>
                    <div class="inline-flex items-center rounded-xl bg-slate-100 p-1" role="group" aria-label="Urutan data grafik">
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-bold transition"
                            :class="sortDirection === 'desc' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500 hover:text-slate-700'"
                            @click="sortDirection = 'desc'"
                        >
                            <BarsArrowDownIcon class="h-3.5 w-3.5" />
                            <span>DESC</span>
                        </button>
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-bold transition"
                            :class="sortDirection === 'asc' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500 hover:text-slate-700'"
                            @click="sortDirection = 'asc'"
                        >
                            <BarsArrowUpIcon class="h-3.5 w-3.5" />
                            <span>ASC</span>
                        </button>
                    </div>
                </header>

                <div v-if="loading" class="m-5 h-80 animate-pulse rounded-xl bg-slate-100"></div>

                <div v-else-if="chartRows.length" class="grid lg:grid-cols-[1.15fr_.85fr]">
                    <div class="min-w-0 border-b border-slate-100 p-4 lg:border-b-0 lg:border-r">
                        <div v-if="hasQueueAndDuration" class="space-y-6">
                            <div>
                                <p class="mb-2 text-xs font-bold text-violet-700">Jumlah Antrian</p>
                                <VueApexCharts type="bar" :height="Math.min(420, Math.max(220, chartRows.length * 40))" :options="queueChartOptions" :series="queueSeries" />
                            </div>
                            <div class="border-t border-slate-100 pt-5">
                                <p class="mb-2 text-xs font-bold text-pink-700">Rata-rata Waktu Dilayani (Menit)</p>
                                <VueApexCharts type="bar" :height="Math.min(420, Math.max(220, chartRows.length * 40))" :options="durationChartOptions" :series="durationSeries" />
                            </div>
                        </div>

                        <div v-else-if="isStockRecapSection" class="space-y-6">
                            <div>
                                <p class="mb-2 text-xs font-bold text-teal-700">Nilai Aset (Rp)</p>
                                <VueApexCharts type="bar" :height="Math.min(420, Math.max(220, chartRows.length * 40))" :options="stockValueOptions" :series="stockValueSeries" />
                            </div>
                            <div class="border-t border-slate-100 pt-5">
                                <p class="mb-2 text-xs font-bold text-sky-700">Total Sisa Stok</p>
                                <VueApexCharts type="bar" :height="Math.min(420, Math.max(220, chartRows.length * 40))" :options="stockQtyOptions" :series="stockQtySeries" />
                            </div>
                        </div>

                        <div v-else-if="isMedicineUsageValueSection" class="space-y-6">
                            <div>
                                <p class="mb-2 text-xs font-bold text-sky-700">Jumlah Obat Keluar</p>
                                <VueApexCharts type="bar" :height="Math.min(420, Math.max(220, chartRows.length * 40))" :options="usageQtyOptions" :series="usageQtySeries" />
                            </div>
                            <div class="border-t border-slate-100 pt-5">
                                <p class="mb-2 text-xs font-bold text-teal-700">Total Nilai Pemberian (Rp)</p>
                                <VueApexCharts type="bar" :height="Math.min(420, Math.max(220, chartRows.length * 40))" :options="usageValueOptions" :series="usageValueSeries" />
                            </div>
                        </div>

                        <VueApexCharts
                            v-else-if="chartSeries.length"
                            :type="section.monthly ? 'line' : 'bar'"
                            :height="section.monthly ? 400 : Math.min(720, Math.max(340, chartRows.length * 44))"
                            :options="chartOptions"
                            :series="chartSeries"
                        />
                    </div>

                    <div class="max-h-[680px] divide-y divide-slate-100 overflow-auto">
                        <article v-for="(row, index) in chartRows" :key="index" class="grid grid-cols-[30px_minmax(0,1fr)_auto] items-center gap-3 px-4 py-3">
                            <span class="grid h-7 w-7 place-items-center rounded-lg text-[10px] font-black" :class="module === 'mutu' ? 'bg-purple-50 text-purple-700' : 'bg-sky-50 text-sky-700'">{{ index + 1 }}</span>
                            <div class="min-w-0">
                                <strong class="block truncate text-xs text-slate-700" :title="rowLabel(row)">{{ rowLabel(row) }}</strong>
                                <p v-if="isEmergencyStock" class="mt-0.5 truncate text-[10px] text-slate-400">
                                    {{ row.jenis }} · {{ row.lokasi || 'Tanpa stok depo aktif' }}
                                </p>
                                <p v-else-if="isStockRecapSection" class="mt-0.5 text-[10px] text-slate-400">
                                    {{ formatNumber(row.jumlah_item) }} item · {{ formatNumber(row.stok) }} stok
                                </p>
                                <p v-else-if="isExpiredReport" class="mt-0.5 truncate text-[10px] text-slate-400">
                                    Batch {{ row.no_batch || '-' }} · Exp {{ row.tgl_kadaluarsa || '-' }} · {{ row.lokasi || 'Lokasi tidak tercatat' }}
                                </p>
                                <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-100">
                                    <i class="block h-full rounded-full" :class="module === 'mutu' ? 'bg-gradient-to-r from-violet-500 to-fuchsia-400' : isEmergencyStock ? 'bg-gradient-to-r from-rose-500 to-amber-400' : 'bg-gradient-to-r from-sky-500 to-cyan-400'" :style="{ width: `${Math.max(3, rowTotal(row) / maximum * 100)}%` }"></i>
                                </div>
                            </div>

                            <div v-if="hasQueueAndDuration" class="text-right">
                                <b class="block text-xs text-slate-900">{{ formatNumber(row.jumlah_antrian) }} antrian</b>
                                <small class="block text-[10px] font-semibold text-pink-600">{{ formatDuration(row.rata_rata) }}</small>
                            </div>
                            <div v-else-if="isStockRecapSection || isStockDetailSection" class="text-right">
                                <b class="block text-xs text-slate-900">{{ formatRupiah(row.nilai_aset) }}</b>
                                <small class="block text-[10px] font-semibold text-sky-700">{{ formatNumber(row.stok) }} stok</small>
                            </div>
                            <div v-else-if="isEmergencyStock" class="text-right">
                                <b class="block text-xs text-rose-700">{{ formatNumber(row.saat_ini) }} / Min {{ formatNumber(row.minimal) }}</b>
                                <span class="mt-0.5 inline-block rounded-full px-2 py-0.5 text-[9px] font-bold" :class="stockStatusTone(row.status_stok)">
                                    {{ row.status_stok }}
                                </span>
                            </div>
                            <div v-else-if="isExpiredReport" class="text-right">
                                <b class="block text-xs text-slate-900">{{ formatNumber(row.sisa) }} {{ row.satuan || 'unit' }}</b>
                                <span class="mt-0.5 inline-block rounded-full px-2 py-0.5 text-[9px] font-bold" :class="expiryBadgeTone(row.sisa_hari)">
                                    {{ formatNumber(row.sisa_hari) }} hari
                                </span>
                            </div>
                            <div v-else-if="isMedicineUsageWithQtyAndValue || isMedicineByUnit" class="text-right">
                                <b class="block text-xs text-sky-700">{{ formatNumber(row.jumlah) }} keluar</b>
                                <small class="block text-[10px] font-semibold text-slate-500">{{ formatRupiah(row.total) }}</small>
                            </div>
                            <b v-else class="text-xs text-slate-900">{{ formatValue(rowTotal(row), section.chartKeys[0]) }}</b>
                        </article>
                    </div>
                </div>

                <div v-else class="grid h-72 place-items-center text-sm text-slate-400">Tidak ada data untuk divisualisasikan.</div>
            </section>

            <section v-if="showDetailTable" class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <header class="flex flex-col gap-3 border-b border-slate-100 p-5 lg:flex-row lg:items-center lg:justify-between">
                    <div>
                        <p class="text-[10px] font-black uppercase tracking-wider text-sky-600">Detail Lengkap</p>
                        <h2 class="mt-1 text-xl font-bold text-slate-900">
                            {{ isEmergencyStock ? 'Rincian Darurat Stok (Stok Saat Ini vs Batas Minimal)' : isExpiredReport ? 'Detail Obat Masuk Kedaluwarsa 3 Bulan' : isStockDetailSection ? 'Rincian Sisa Stok & Nilai Aset per Barang dan Depo' : `Detail Nama Obat & Jumlah Dikeluarkan (${report === 'obat-per-poli' ? 'Per Poliklinik' : 'Per Dokter'})` }}
                        </h2>
                        <p class="mt-1 text-xs text-slate-400">
                            {{ formatNumber(filteredDetailRows.length) }} baris data
                            <template v-if="isMedicineByUnit"> · Total {{ formatNumber(detailQtySum) }} obat keluar · {{ formatRupiah(detailValueSum) }}</template>
                            <template v-else-if="isStockDetailSection"> · Total {{ formatNumber(detailQtySum) }} stok · {{ formatRupiah(detailValueSum) }}</template>
                            <template v-else-if="isExpiredReport"> · Total sisa {{ formatNumber(detailQtySum) }} unit menjelang kedaluwarsa</template>
                            <template v-else-if="isEmergencyStock"> · Total stok saat ini {{ formatNumber(detailQtySum) }} · Total kekurangan {{ formatNumber(detailValueSum) }}</template>
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <div v-if="isEmergencyStock" class="flex flex-wrap gap-1 rounded-xl bg-slate-100 p-1">
                            <button
                                v-for="option in [['all','Semua'],['Stok Habis','Habis'],['Di Bawah Minimal','Di Bawah Min'],['Tepat Batas Minimal','Batas Min']]"
                                :key="option[0]"
                                type="button"
                                class="rounded-lg px-2.5 py-1.5 text-[11px] font-bold"
                                :class="detailStatusFilter === option[0] ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500'"
                                @click="detailStatusFilter = option[0]"
                            >
                                {{ option[1] }}
                            </button>
                        </div>
                        <select v-if="unitFilterOptions.length" v-model="detailUnitFilter" class="h-10 rounded-xl border border-slate-200 bg-slate-50 px-3 text-xs font-semibold text-slate-700">
                            <option value="">{{ isStockDetailSection || isExpiredReport ? 'Semua Depo' : (report === 'obat-per-poli' ? 'Semua Poliklinik' : 'Semua Dokter') }}</option>
                            <option v-for="option in unitFilterOptions" :key="option" :value="option">{{ option }}</option>
                        </select>
                        <label class="flex items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 px-3">
                            <MagnifyingGlassIcon class="h-4 w-4 text-slate-400" />
                            <input v-model="detailSearch" class="h-10 w-52 bg-transparent text-xs outline-none" placeholder="Cari nama obat / unit / depo...">
                        </label>
                    </div>
                </header>

                <div class="overflow-x-auto">
                    <table v-if="isMedicineByUnit" class="w-full min-w-[920px] border-collapse text-left text-xs">
                        <thead>
                            <tr class="bg-slate-50 text-slate-500">
                                <th class="px-4 py-3">No.</th>
                                <th class="px-4 py-3">{{ report === 'obat-per-poli' ? 'Poliklinik' : 'Dokter' }}</th>
                                <th class="px-4 py-3">Kode Obat</th>
                                <th class="px-4 py-3">Nama Obat</th>
                                <th class="px-4 py-3">Satuan</th>
                                <th class="px-4 py-3 text-right">Jumlah Keluar</th>
                                <th class="px-4 py-3 text-right">Biaya Obat</th>
                                <th class="px-4 py-3 text-right">Embalase</th>
                                <th class="px-4 py-3 text-right">Tuslah</th>
                                <th class="px-4 py-3 text-right">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(row, index) in paginatedDetailRows" :key="`${row.kode}-${row.kode_brng}-${index}`" class="border-t border-slate-100 hover:bg-sky-50/40">
                                <td class="px-4 py-3 text-slate-400">{{ (detailPage - 1) * detailPerPage + index + 1 }}</td>
                                <td class="px-4 py-3 font-semibold text-slate-700">{{ row.unit }}</td>
                                <td class="px-4 py-3 text-slate-500">{{ row.kode_brng }}</td>
                                <td class="px-4 py-3 font-semibold text-slate-900">{{ row.nama_brng }}</td>
                                <td class="px-4 py-3 text-slate-500">{{ row.satuan || '-' }}</td>
                                <td class="px-4 py-3 text-right font-bold text-sky-700">{{ formatNumber(row.jumlah) }}</td>
                                <td class="px-4 py-3 text-right text-slate-700">{{ formatRupiah(row.biaya_obat) }}</td>
                                <td class="px-4 py-3 text-right text-slate-600">{{ formatRupiah(row.embalase) }}</td>
                                <td class="px-4 py-3 text-right text-slate-600">{{ formatRupiah(row.tuslah) }}</td>
                                <td class="px-4 py-3 text-right font-bold text-slate-900">{{ formatRupiah(row.total) }}</td>
                            </tr>
                            <tr v-if="!paginatedDetailRows.length">
                                <td colspan="10" class="px-4 py-14 text-center text-slate-400">Tidak ada detail obat yang cocok.</td>
                            </tr>
                        </tbody>
                    </table>

                    <table v-else-if="isEmergencyStock" class="w-full min-w-[920px] border-collapse text-left text-xs">
                        <thead>
                            <tr class="bg-slate-50 text-slate-500">
                                <th class="px-4 py-3">No.</th>
                                <th class="px-4 py-3">Kode</th>
                                <th class="px-4 py-3">Nama Barang</th>
                                <th class="px-4 py-3">Jenis</th>
                                <th class="px-4 py-3">Satuan</th>
                                <th class="px-4 py-3 text-right">Stok Saat Ini</th>
                                <th class="px-4 py-3 text-right">Batas Minimal</th>
                                <th class="px-4 py-3 text-right">Kekurangan</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3">Lokasi / Depo</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(row, index) in paginatedDetailRows" :key="`${row.kode_brng}-${index}`" class="border-t border-slate-100 hover:bg-rose-50/30">
                                <td class="px-4 py-3 text-slate-400">{{ (detailPage - 1) * detailPerPage + index + 1 }}</td>
                                <td class="px-4 py-3 text-slate-500">{{ row.kode_brng }}</td>
                                <td class="px-4 py-3 font-semibold text-slate-900">{{ row.nama_brng }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ row.jenis }}</td>
                                <td class="px-4 py-3 text-slate-500">{{ row.satuan }}</td>
                                <td class="px-4 py-3 text-right font-bold" :class="Number(row.saat_ini || 0) <= 0 ? 'text-rose-600' : 'text-amber-700'">{{ formatNumber(row.saat_ini) }}</td>
                                <td class="px-4 py-3 text-right font-semibold text-slate-700">{{ formatNumber(row.minimal) }}</td>
                                <td class="px-4 py-3 text-right font-bold text-rose-700">{{ formatNumber(row.kekurangan) }}</td>
                                <td class="px-4 py-3">
                                    <span class="rounded-full px-2.5 py-1 text-[10px] font-bold" :class="stockStatusTone(row.status_stok)">{{ row.status_stok }}</span>
                                </td>
                                <td class="px-4 py-3 text-slate-600">{{ row.lokasi }}</td>
                            </tr>
                            <tr v-if="!paginatedDetailRows.length">
                                <td colspan="10" class="px-4 py-14 text-center text-slate-400">Tidak ada item darurat stok yang cocok.</td>
                            </tr>
                        </tbody>
                    </table>

                    <table v-else-if="isExpiredReport" class="w-full min-w-[1040px] border-collapse text-left text-xs">
                        <thead>
                            <tr class="bg-slate-50 text-slate-500">
                                <th class="px-4 py-3">No.</th>
                                <th class="px-4 py-3">Kode Obat</th>
                                <th class="px-4 py-3">Nama Obat</th>
                                <th class="px-4 py-3">No. Batch</th>
                                <th class="px-4 py-3">Lokasi / Depo</th>
                                <th class="px-4 py-3">Satuan</th>
                                <th class="px-4 py-3">Tgl Datang</th>
                                <th class="px-4 py-3">Kedaluwarsa</th>
                                <th class="px-4 py-3 text-center">Sisa Hari</th>
                                <th class="px-4 py-3">No. Faktur</th>
                                <th class="px-4 py-3 text-right">Harga Dasar</th>
                                <th class="px-4 py-3 text-right">Jml Beli</th>
                                <th class="px-4 py-3 text-right">Sisa</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(row, index) in paginatedDetailRows" :key="`${row.kode_brng}-${row.no_batch}-${index}`" class="border-t border-slate-100 hover:bg-amber-50/30">
                                <td class="px-4 py-3 text-slate-400">{{ (detailPage - 1) * detailPerPage + index + 1 }}</td>
                                <td class="px-4 py-3 font-semibold text-slate-600">{{ row.kode_brng }}</td>
                                <td class="px-4 py-3 font-semibold text-slate-900">{{ row.nama_brng }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ row.no_batch || '-' }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ row.lokasi || '-' }}</td>
                                <td class="px-4 py-3 text-slate-500">{{ row.satuan || '-' }}</td>
                                <td class="px-4 py-3 text-slate-500">{{ row.tgl_beli || '-' }}</td>
                                <td class="px-4 py-3 font-semibold text-rose-700">{{ row.tgl_kadaluarsa || '-' }}</td>
                                <td class="px-4 py-3 text-center">
                                    <span class="rounded-full px-2.5 py-1 text-[10px] font-bold" :class="expiryBadgeTone(row.sisa_hari)">{{ formatNumber(row.sisa_hari) }} hari</span>
                                </td>
                                <td class="px-4 py-3 text-slate-500">{{ row.no_faktur || '-' }}</td>
                                <td class="px-4 py-3 text-right text-slate-600">{{ formatRupiah(row.dasar) }}</td>
                                <td class="px-4 py-3 text-right text-slate-600">{{ formatNumber(row.jumlahbeli) }}</td>
                                <td class="px-4 py-3 text-right font-bold text-slate-900">{{ formatNumber(row.sisa) }}</td>
                            </tr>
                            <tr v-if="!paginatedDetailRows.length">
                                <td colspan="13" class="px-4 py-14 text-center text-slate-400">Tidak ada detail obat kedaluwarsa yang cocok.</td>
                            </tr>
                        </tbody>
                    </table>

                    <table v-else-if="isStockDetailSection" class="w-full min-w-[920px] border-collapse text-left text-xs">
                        <thead>
                            <tr class="bg-slate-50 text-slate-500">
                                <th class="px-4 py-3">No.</th>
                                <th class="px-4 py-3">Depo / Lokasi</th>
                                <th class="px-4 py-3">Kode</th>
                                <th class="px-4 py-3">Nama Barang</th>
                                <th class="px-4 py-3">Jenis</th>
                                <th class="px-4 py-3">Satuan</th>
                                <th class="px-4 py-3 text-right">Harga Dasar</th>
                                <th class="px-4 py-3 text-right">Stok</th>
                                <th class="px-4 py-3 text-right">Nilai Aset</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(row, index) in paginatedDetailRows" :key="`${row.lokasi}-${row.kode_brng}-${index}`" class="border-t border-slate-100 hover:bg-teal-50/40">
                                <td class="px-4 py-3 text-slate-400">{{ (detailPage - 1) * detailPerPage + index + 1 }}</td>
                                <td class="px-4 py-3 font-semibold text-teal-700">{{ row.lokasi }}</td>
                                <td class="px-4 py-3 text-slate-500">{{ row.kode_brng }}</td>
                                <td class="px-4 py-3 font-semibold text-slate-900">{{ row.nama_brng }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ row.jenis }}</td>
                                <td class="px-4 py-3 text-slate-500">{{ row.satuan }}</td>
                                <td class="px-4 py-3 text-right text-slate-600">{{ formatRupiah(row.harga) }}</td>
                                <td class="px-4 py-3 text-right font-bold text-sky-700">{{ formatNumber(row.stok) }}</td>
                                <td class="px-4 py-3 text-right font-bold text-slate-900">{{ formatRupiah(row.nilai_aset) }}</td>
                            </tr>
                            <tr v-if="!paginatedDetailRows.length">
                                <td colspan="9" class="px-4 py-14 text-center text-slate-400">Tidak ada data stok yang cocok.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <nav v-if="detailTotalPages > 1" class="flex items-center justify-center gap-2 border-t border-slate-100 p-4">
                    <button class="grid h-9 w-9 place-items-center rounded-lg border border-slate-200 disabled:opacity-30" :disabled="detailPage === 1" @click="detailPage--"><ChevronLeftIcon class="h-4 w-4" /></button>
                    <span class="text-xs font-bold text-slate-500">Halaman {{ detailPage }} dari {{ detailTotalPages }}</span>
                    <button class="grid h-9 w-9 place-items-center rounded-lg border border-slate-200 disabled:opacity-30" :disabled="detailPage === detailTotalPages" @click="detailPage++"><ChevronRightIcon class="h-4 w-4" /></button>
                </nav>
            </section>
        </template>
    </div>
</template>
