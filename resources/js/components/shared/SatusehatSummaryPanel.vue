<script setup>
import { computed, defineAsyncComponent, ref } from 'vue';
import { BarsArrowDownIcon, BarsArrowUpIcon } from '@heroicons/vue/24/outline';

const VueApexCharts = defineAsyncComponent(() => import('vue3-apexcharts'));

const props = defineProps({
    satusehat: { type: Object, default: null },
    trendCategories: { type: Array, default: () => [] },
    sentSeries: { type: Array, default: () => [] },
    totalSeries: { type: Array, default: () => [] },
    percentageSeries: { type: Array, default: () => [] },
    loading: { type: Boolean, default: false },
});

const activeTab = ref('trend');
const unitSort = ref('desc');
const categorySort = ref('desc');
const selectedGroup = ref('Semua');
const onlyActiveCategories = ref(false);

const units = computed(() => {
    const list = [...(props.satusehat?.byUnit || [])];
    const dir = unitSort.value === 'asc' ? 1 : -1;
    return list.sort((a, b) => (Number(a.sent || 0) - Number(b.sent || 0)) * dir || String(a.unit || '').localeCompare(String(b.unit || ''), 'id'));
});
const unitMax = computed(() => Math.max(1, ...units.value.map((row) => Number(row.sent || 0))));
const instalasis = computed(() => props.satusehat?.byInstalasi || []);

const allCategories = computed(() => props.satusehat?.categories || []);
const categoryGroups = computed(() => props.satusehat?.byGroup || []);
const activeCategoriesCount = computed(() => Number(props.satusehat?.activeCategoriesCount ?? allCategories.value.filter((item) => Number(item.sent || 0) > 0).length));
const totalCategoriesCount = computed(() => Number(props.satusehat?.totalCategoriesCount ?? allCategories.value.length));
const totalAllResourcesSent = computed(() => Number(props.satusehat?.totalAllResourcesSent ?? props.satusehat?.totalSent ?? 0));

const previewCategories = computed(() => {
    const list = [...allCategories.value];
    const active = list.filter((item) => Number(item.sent || 0) > 0);
    const inactive = list.filter((item) => Number(item.sent || 0) === 0);
    return [...active.sort((a, b) => Number(b.sent || 0) - Number(a.sent || 0)), ...inactive].slice(0, 8);
});

const filteredCategories = computed(() => {
    let list = [...allCategories.value];
    if (selectedGroup.value !== 'Semua') {
        list = list.filter((item) => item.group === selectedGroup.value);
    }
    if (onlyActiveCategories.value) {
        list = list.filter((item) => Number(item.sent || 0) > 0);
    }
    const dir = categorySort.value === 'asc' ? 1 : -1;
    return list.sort((a, b) => (Number(a.sent || 0) - Number(b.sent || 0)) * dir || String(a.label || '').localeCompare(String(b.label || ''), 'id'));
});

const categoryMax = computed(() => Math.max(1, ...filteredCategories.value.map((row) => Number(row.sent || 0))));

const categoryChartRows = computed(() => {
    const activeRows = filteredCategories.value.filter((row) => Number(row.sent || 0) > 0);
    return activeRows.length ? activeRows : filteredCategories.value.slice(0, 8);
});

const categoryChartSeries = computed(() => [
    { name: 'Data Terkirim', data: categoryChartRows.value.map((row) => Number(row.sent || 0)) },
]);

const categoryChartHeight = computed(() => Math.max(240, Math.min(480, categoryChartRows.value.length * 36 + 70)));

const categoryChartOptions = computed(() => ({
    chart: { toolbar: { show: false }, zoom: { enabled: false }, fontFamily: 'inherit', foreColor: '#64748b', animations: { enabled: true, speed: 240, dynamicAnimation: { enabled: false } } },
    colors: ['#0284c7'],
    plotOptions: {
        bar: {
            horizontal: true,
            borderRadius: 6,
            barHeight: '62%',
            distributed: false,
        },
    },
    dataLabels: {
        enabled: true,
        textAnchor: 'start',
        offsetX: 6,
        formatter: (value) => Number(value || 0).toLocaleString('id-ID'),
        style: { fontSize: '11px', fontWeight: 700, colors: ['#0f172a'] },
    },
    grid: { borderColor: '#e2e8f0', strokeDashArray: 4, xaxis: { lines: { show: true } }, yaxis: { lines: { show: false } } },
    xaxis: {
        categories: categoryChartRows.value.map((row) => row.label),
        labels: { formatter: (value) => Math.round(Number(value || 0)).toLocaleString('id-ID'), style: { colors: '#94a3b8', fontSize: '10px' } },
    },
    yaxis: {
        labels: { maxWidth: 180, style: { colors: '#334155', fontSize: '11px', fontWeight: 600 } },
    },
    tooltip: {
        y: {
            formatter: (value, { dataPointIndex }) => {
                const row = categoryChartRows.value[dataPointIndex];
                const visits = Number(row?.visits || 0).toLocaleString('id-ID');
                const pct = Number(row?.percentage || 0).toLocaleString('id-ID', { maximumFractionDigits: 1 });
                return `${Number(value || 0).toLocaleString('id-ID')} record · ${visits} kunjungan (${pct}%)`;
            },
        },
    },
}));

const hasTrendData = computed(() => (props.sentSeries || []).some((value) => Number(value) > 0) || (props.totalSeries || []).some((value) => Number(value) > 0));
const hasCategoryChartData = computed(() => categoryChartRows.value.some((row) => Number(row.sent || 0) > 0));

const chartSeries = computed(() => [
    { name: 'Data Terkirim', type: 'column', data: props.sentSeries },
    { name: 'Persentase Terkirim (%)', type: 'line', data: props.percentageSeries },
]);

const chartOptions = computed(() => ({
    chart: { toolbar: { show: false }, zoom: { enabled: false }, fontFamily: 'inherit', foreColor: '#64748b', animations: { enabled: true, speed: 240, dynamicAnimation: { enabled: false } } },
    colors: ['#0284c7', '#10b981'],
    stroke: { width: [0, 3], curve: 'smooth' },
    plotOptions: { bar: { borderRadius: 6, columnWidth: '46%' } },
    markers: { size: [0, 4], hover: { size: 6 } },
    dataLabels: {
        enabled: true,
        enabledOnSeries: [0, 1],
        formatter: (value, { seriesIndex }) => seriesIndex === 1
            ? `${Number(value || 0).toLocaleString('id-ID', { maximumFractionDigits: 1 })}%`
            : Number(value || 0).toLocaleString('id-ID'),
        style: { fontSize: '10px', fontWeight: 700 },
        background: { enabled: true, borderRadius: 4, padding: 3, opacity: 0.88, borderWidth: 0 },
    },
    grid: { borderColor: '#e2e8f0', strokeDashArray: 4, padding: { top: 18 } },
    xaxis: { categories: props.trendCategories, labels: { style: { colors: '#94a3b8', fontSize: '10px' } } },
    yaxis: [
        {
            min: 0,
            forceNiceScale: true,
            title: { text: 'Jumlah Terkirim', style: { fontSize: '10px', color: '#64748b', fontWeight: 700 } },
            labels: { formatter: (value) => Math.round(value).toLocaleString('id-ID') },
        },
        {
            opposite: true,
            min: 0,
            max: 100,
            title: { text: 'Persentase (%)', style: { fontSize: '10px', color: '#059669', fontWeight: 700 } },
            labels: { formatter: (value) => `${Math.round(value)}%` },
        },
    ],
    legend: { position: 'top', horizontalAlign: 'right', fontSize: '11px' },
    tooltip: {
        shared: true,
        intersect: false,
        y: {
            formatter: (value, { seriesIndex, dataPointIndex }) => {
                if (seriesIndex === 1) {
                    return `${Number(value || 0).toLocaleString('id-ID', { maximumFractionDigits: 1 })}%`;
                }
                const total = Number(props.totalSeries?.[dataPointIndex] || 0);
                return `${Number(value || 0).toLocaleString('id-ID')} terkirim dari ${total.toLocaleString('id-ID')} kunjungan`;
            },
        },
    },
}));

const instalasiTone = (instalasi) => {
    if (instalasi === 'IGD') return 'bg-rose-50 text-rose-700';
    if (instalasi === 'Rawat Inap') return 'bg-indigo-50 text-indigo-700';
    return 'bg-sky-50 text-sky-700';
};

const groupTone = (group) => {
    if (group === 'Kunjungan') return 'bg-sky-50 text-sky-700';
    if (group === 'Klinis') return 'bg-emerald-50 text-emerald-700';
    if (group === 'Farmasi') return 'bg-amber-50 text-amber-700';
    if (group === 'Penunjang') return 'bg-violet-50 text-violet-700';
    return 'bg-slate-100 text-slate-600';
};
</script>

<template>
    <section v-if="satusehat" class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <header class="flex flex-col gap-3 border-b border-slate-100 p-5 lg:flex-row lg:items-center lg:justify-between">
            <div>
                <p class="text-[10px] font-black uppercase tracking-wider text-sky-600">Integrasi Kemenkes · Satu Sehat</p>
                <h2 class="mt-1 text-xl font-bold text-slate-900">Tren & Kategori Pengiriman Satu Sehat</h2>
                <p class="mt-1 text-xs text-slate-400">Capaian pengiriman resource FHIR Satu Sehat (Encounter, Condition, Observation TTV, Procedure, Clinical Impression, CarePlan, Medication, Penunjang, dll.) beserta unit pengirim.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button
                    type="button"
                    class="rounded-xl px-4 py-2 text-xs font-bold transition"
                    :class="activeTab === 'trend' ? 'bg-sky-600 text-white shadow' : 'border border-slate-200 bg-slate-50 text-slate-500 hover:bg-slate-100'"
                    @click="activeTab = 'trend'"
                >
                    Tren Pengiriman
                </button>
                <button
                    type="button"
                    class="rounded-xl px-4 py-2 text-xs font-bold transition"
                    :class="activeTab === 'categories' ? 'bg-sky-600 text-white shadow' : 'border border-slate-200 bg-slate-50 text-slate-500 hover:bg-slate-100'"
                    @click="activeTab = 'categories'"
                >
                    Kategori Pengiriman ({{ activeCategoriesCount }}/{{ totalCategoriesCount }})
                </button>
                <button
                    type="button"
                    class="rounded-xl px-4 py-2 text-xs font-bold transition"
                    :class="activeTab === 'units' ? 'bg-sky-600 text-white shadow' : 'border border-slate-200 bg-slate-50 text-slate-500 hover:bg-slate-100'"
                    @click="activeTab = 'units'"
                >
                    Unit / Instalasi ({{ units.length }})
                </button>
            </div>
        </header>

        <div class="grid gap-3 border-b border-slate-100 bg-slate-50/70 p-4 sm:grid-cols-2 xl:grid-cols-4">
            <article class="rounded-xl bg-white p-4 shadow-xs">
                <small class="block text-[10px] font-bold uppercase text-slate-400">Encounter Terkirim</small>
                <strong class="mt-1 block text-2xl text-sky-700">{{ Number(satusehat.totalSent || 0).toLocaleString('id-ID') }}</strong>
                <span class="mt-1 block text-[10px] text-slate-400">Dari {{ Number(satusehat.totalVisits || 0).toLocaleString('id-ID') }} kunjungan aktif · Belum: {{ Number(satusehat.unsent || 0).toLocaleString('id-ID') }}</span>
            </article>
            <article class="rounded-xl bg-white p-4 shadow-xs">
                <small class="block text-[10px] font-bold uppercase text-slate-400">Persentase Encounter</small>
                <strong class="mt-1 block text-2xl text-emerald-700">{{ Number(satusehat.percentage || 0).toLocaleString('id-ID', { maximumFractionDigits: 1 }) }}%</strong>
                <span class="mt-1 block text-[10px] text-slate-400">Rasio kunjungan memiliki ID Encounter</span>
            </article>
            <article class="rounded-xl bg-white p-4 shadow-xs">
                <small class="block text-[10px] font-bold uppercase text-slate-400">Total Data Resource FHIR</small>
                <strong class="mt-1 block text-2xl text-indigo-700">{{ totalAllResourcesSent.toLocaleString('id-ID') }}</strong>
                <span class="mt-1 block text-[10px] text-slate-400">{{ activeCategoriesCount }} dari {{ totalCategoriesCount }} kategori pengiriman aktif</span>
            </article>
            <article class="rounded-xl bg-white p-4 shadow-xs">
                <small class="block text-[10px] font-bold uppercase text-slate-400">Unit / Instalasi Pengirim</small>
                <strong class="mt-1 block text-2xl text-slate-900">{{ Number(satusehat.activeUnitsCount || 0).toLocaleString('id-ID') }}</strong>
                <span class="mt-1 block text-[10px] text-slate-400">Dari {{ Number(satusehat.totalUnitsCount || 0).toLocaleString('id-ID') }} unit pelayanan tercatat</span>
            </article>
        </div>

        <div v-if="loading" class="m-5 h-72 animate-pulse rounded-xl bg-slate-100"></div>

        <div v-else-if="activeTab === 'trend'" class="p-5">
            <VueApexCharts v-if="hasTrendData" type="line" height="330" :options="chartOptions" :series="chartSeries" />
            <div v-else class="grid h-64 place-items-center rounded-xl border border-dashed border-slate-200 bg-slate-50 text-center text-sm text-slate-400">Belum ada data pengiriman Satu Sehat untuk periode yang dipilih.</div>

            <div v-if="instalasis.length" class="mt-5 grid gap-3 border-t border-slate-100 pt-4 sm:grid-cols-3">
                <article v-for="inst in instalasis" :key="inst.instalasi" class="rounded-xl border border-slate-100 bg-slate-50/70 p-3.5">
                    <div class="flex items-center justify-between gap-2">
                        <span class="rounded-lg px-2 py-0.5 text-[10px] font-bold" :class="instalasiTone(inst.instalasi)">{{ inst.instalasi }}</span>
                        <b class="text-xs font-bold text-emerald-700">{{ Number(inst.percentage || 0).toLocaleString('id-ID', { maximumFractionDigits: 1 }) }}%</b>
                    </div>
                    <p class="mt-2 text-xs text-slate-600">
                        <strong class="text-slate-900">{{ Number(inst.sent || 0).toLocaleString('id-ID') }}</strong>
                        / {{ Number(inst.total || 0).toLocaleString('id-ID') }} terkirim
                    </p>
                    <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-200">
                        <i class="block h-full rounded-full bg-gradient-to-r from-sky-500 to-emerald-500" :style="{ width: `${Math.min(100, Number(inst.percentage || 0))}%` }"></i>
                    </div>
                </article>
            </div>

            <div v-if="previewCategories.length" class="mt-5 border-t border-slate-100 pt-5">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h3 class="text-sm font-bold text-slate-900">Ringkasan Kategori Pengiriman Satu Sehat</h3>
                        <p class="text-[11px] text-slate-400">Menampilkan jumlah record terkirim dan persentase cakupan kunjungan untuk kategori FHIR utama.</p>
                    </div>
                    <button
                        type="button"
                        class="rounded-xl border border-sky-200 bg-sky-50 px-3 py-1.5 text-xs font-bold text-sky-700 transition hover:bg-sky-100"
                        @click="activeTab = 'categories'"
                    >
                        Lihat Semua {{ totalCategoriesCount }} Kategori →
                    </button>
                </div>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <article
                        v-for="cat in previewCategories"
                        :key="cat.key"
                        class="rounded-xl border border-slate-100 bg-slate-50/70 p-3.5 transition hover:border-sky-200 hover:bg-white"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span class="rounded-md px-2 py-0.5 text-[10px] font-bold" :class="groupTone(cat.group)">{{ cat.group }}</span>
                            <span
                                class="rounded-full px-2 py-0.5 text-[10px] font-bold"
                                :class="Number(cat.sent || 0) > 0 ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-400'"
                            >
                                {{ Number(cat.percentage || 0).toLocaleString('id-ID', { maximumFractionDigits: 1 }) }}%
                            </span>
                        </div>
                        <p class="mt-2 truncate text-xs font-bold text-slate-800" :title="cat.label">{{ cat.label }}</p>
                        <p class="mt-1 text-lg font-extrabold text-slate-900">{{ Number(cat.sent || 0).toLocaleString('id-ID') }} <span class="text-[10px] font-semibold text-slate-400">data</span></p>
                        <p class="text-[10px] text-slate-400">{{ Number(cat.visits || 0).toLocaleString('id-ID') }} kunjungan tercakup</p>
                        <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-200">
                            <i class="block h-full rounded-full bg-gradient-to-r from-sky-500 to-emerald-500" :style="{ width: `${Math.min(100, Number(cat.percentage || 0))}%` }"></i>
                        </div>
                    </article>
                </div>
            </div>
        </div>

        <div v-else-if="activeTab === 'categories'">
            <div v-if="categoryGroups.length" class="grid gap-3 border-b border-slate-100 bg-slate-50/40 px-5 py-3.5 sm:grid-cols-2 lg:grid-cols-4">
                <button
                    v-for="grp in categoryGroups"
                    :key="grp.group"
                    type="button"
                    class="flex items-center justify-between rounded-xl border px-3.5 py-2.5 text-left shadow-xs transition"
                    :class="selectedGroup === grp.group ? 'border-sky-500 bg-sky-50/70' : 'border-transparent bg-white hover:border-slate-200'"
                    @click="selectedGroup = selectedGroup === grp.group ? 'Semua' : grp.group"
                >
                    <div>
                        <span class="rounded-md px-2 py-0.5 text-[10px] font-bold" :class="groupTone(grp.group)">{{ grp.group }}</span>
                        <p class="mt-1 text-[11px] text-slate-500">{{ Number(grp.activeCount || 0) }} / {{ Number(grp.totalCount || 0) }} kategori aktif</p>
                    </div>
                    <b class="text-sm font-bold text-slate-900">{{ Number(grp.sent || 0).toLocaleString('id-ID') }}</b>
                </button>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-5 py-3">
                <div class="flex flex-wrap items-center gap-1.5">
                    <button
                        v-for="groupName in ['Semua', 'Kunjungan', 'Klinis', 'Farmasi', 'Penunjang']"
                        :key="groupName"
                        type="button"
                        class="rounded-lg px-2.5 py-1 text-xs font-bold transition"
                        :class="selectedGroup === groupName ? 'bg-sky-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'"
                        @click="selectedGroup = groupName"
                    >
                        {{ groupName }}
                    </button>
                    <label class="ml-2 inline-flex cursor-pointer items-center gap-1.5 text-xs font-semibold text-slate-500">
                        <input v-model="onlyActiveCategories" type="checkbox" class="rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                        <span>Hanya yang aktif</span>
                    </label>
                </div>
                <div class="inline-flex items-center rounded-xl bg-slate-100 p-1" role="group" aria-label="Urutan kategori Satu Sehat">
                    <button type="button" class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1 text-xs font-bold transition" :class="categorySort === 'desc' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500'" @click="categorySort = 'desc'"><BarsArrowDownIcon class="h-3.5 w-3.5" />DESC</button>
                    <button type="button" class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1 text-xs font-bold transition" :class="categorySort === 'asc' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500'" @click="categorySort = 'asc'"><BarsArrowUpIcon class="h-3.5 w-3.5" />ASC</button>
                </div>
            </div>

            <div class="border-b border-slate-100 p-5">
                <VueApexCharts v-if="hasCategoryChartData" type="bar" :height="categoryChartHeight" :options="categoryChartOptions" :series="categoryChartSeries" />
                <div v-else class="grid h-48 place-items-center rounded-xl border border-dashed border-slate-200 bg-slate-50 text-center text-sm text-slate-400">Belum ada data pengiriman kategori Satu Sehat untuk filter yang dipilih.</div>
            </div>

            <div class="max-h-[460px] divide-y divide-slate-100 overflow-auto">
                <article v-for="(cat, index) in filteredCategories" :key="cat.key" class="grid grid-cols-[32px_minmax(0,1fr)_auto] items-start gap-3 px-5 py-3.5">
                    <span class="grid h-7 w-7 place-items-center rounded-lg text-[10px] font-black" :class="Number(cat.sent || 0) > 0 ? 'bg-sky-50 text-sky-700' : 'bg-slate-100 text-slate-400'">{{ index + 1 }}</span>
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <strong class="text-xs text-slate-800">{{ cat.label }}</strong>
                            <span class="rounded-md px-2 py-0.5 text-[10px] font-bold" :class="groupTone(cat.group)">{{ cat.group }}</span>
                            <span
                                class="rounded-full px-2 py-0.5 text-[10px] font-bold"
                                :class="Number(cat.sent || 0) > 0 ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-400'"
                            >
                                {{ Number(cat.sent || 0) > 0 ? 'Aktif' : 'Belum Ada' }}
                            </span>
                        </div>
                        <p class="mt-0.5 text-[11px] text-slate-400">{{ cat.description }}</p>
                        <div v-if="cat.subItems && cat.subItems.length" class="mt-1.5 flex flex-wrap gap-1.5">
                            <span
                                v-for="sub in cat.subItems"
                                :key="`${cat.key}-${sub.label}`"
                                class="rounded-md border border-slate-200 bg-slate-50 px-2 py-0.5 text-[10px] font-semibold text-slate-600"
                            >
                                {{ sub.label }}: <strong class="text-slate-900">{{ Number(sub.sent || 0).toLocaleString('id-ID') }}</strong>
                            </span>
                        </div>
                        <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-100">
                            <i class="block h-full rounded-full bg-gradient-to-r from-sky-500 to-emerald-400" :style="{ width: `${Number(cat.sent || 0) > 0 ? Math.max(3, Number(cat.sent || 0) / categoryMax * 100) : 0}%` }"></i>
                        </div>
                    </div>
                    <div class="text-right">
                        <b class="block text-sm text-slate-900">{{ Number(cat.sent || 0).toLocaleString('id-ID') }}</b>
                        <span class="block text-[10px] text-slate-400">{{ Number(cat.visits || 0).toLocaleString('id-ID') }} kunjungan</span>
                        <span
                            class="mt-0.5 inline-block rounded-full px-2 py-0.5 text-[10px] font-bold"
                            :class="Number(cat.sent || 0) > 0 ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-400'"
                        >
                            {{ Number(cat.percentage || 0).toLocaleString('id-ID', { maximumFractionDigits: 1 }) }}%
                        </span>
                    </div>
                </article>
                <div v-if="!filteredCategories.length" class="p-12 text-center text-sm text-slate-400">Tidak ada kategori pengiriman Satu Sehat yang cocok dengan filter ini.</div>
            </div>
        </div>

        <div v-else>
            <div v-if="instalasis.length" class="grid gap-3 border-b border-slate-100 bg-slate-50/40 px-5 py-3.5 sm:grid-cols-3">
                <article v-for="inst in instalasis" :key="inst.instalasi" class="flex items-center justify-between rounded-xl bg-white px-3.5 py-2.5 shadow-xs">
                    <div>
                        <span class="rounded-md px-2 py-0.5 text-[10px] font-bold" :class="instalasiTone(inst.instalasi)">{{ inst.instalasi }}</span>
                        <p class="mt-1 text-[11px] text-slate-500">{{ Number(inst.sent || 0).toLocaleString('id-ID') }} / {{ Number(inst.total || 0).toLocaleString('id-ID') }} terkirim</p>
                    </div>
                    <b class="text-sm font-bold text-emerald-700">{{ Number(inst.percentage || 0).toLocaleString('id-ID', { maximumFractionDigits: 1 }) }}%</b>
                </article>
            </div>
            <div class="flex items-center justify-between border-b border-slate-100 px-5 py-3">
                <span class="text-xs font-semibold text-slate-500">{{ units.length }} unit/instalasi sudah mengirimkan data Satu Sehat</span>
                <div class="inline-flex items-center rounded-xl bg-slate-100 p-1" role="group" aria-label="Urutan unit pengirim Satu Sehat">
                    <button type="button" class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1 text-xs font-bold transition" :class="unitSort === 'desc' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500'" @click="unitSort = 'desc'"><BarsArrowDownIcon class="h-3.5 w-3.5" />DESC</button>
                    <button type="button" class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1 text-xs font-bold transition" :class="unitSort === 'asc' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500'" @click="unitSort = 'asc'"><BarsArrowUpIcon class="h-3.5 w-3.5" />ASC</button>
                </div>
            </div>
            <div class="max-h-[420px] divide-y divide-slate-100 overflow-auto">
                <article v-for="(row, index) in units" :key="`${row.instalasi}-${row.unit}`" class="grid grid-cols-[32px_minmax(0,1fr)_auto] items-center gap-3 px-5 py-3">
                    <span class="grid h-7 w-7 place-items-center rounded-lg bg-sky-50 text-[10px] font-black text-sky-700">{{ index + 1 }}</span>
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <strong class="truncate text-xs text-slate-800">{{ row.unit }}</strong>
                            <span class="rounded-md px-2 py-0.5 text-[10px] font-bold" :class="instalasiTone(row.instalasi)">{{ row.instalasi }}</span>
                        </div>
                        <p class="mt-0.5 text-[10px] text-slate-400">Terkirim {{ Number(row.sent || 0).toLocaleString('id-ID') }} dari {{ Number(row.total || 0).toLocaleString('id-ID') }} kunjungan</p>
                        <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-slate-100">
                            <i class="block h-full rounded-full bg-gradient-to-r from-sky-500 to-emerald-400" :style="{ width: `${Math.max(3, Number(row.sent || 0) / unitMax * 100)}%` }"></i>
                        </div>
                    </div>
                    <div class="text-right">
                        <b class="block text-sm text-slate-900">{{ Number(row.sent || 0).toLocaleString('id-ID') }}</b>
                        <span class="inline-block rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-bold text-emerald-700">{{ Number(row.percentage || 0).toLocaleString('id-ID', { maximumFractionDigits: 1 }) }}%</span>
                    </div>
                </article>
                <div v-if="!units.length" class="p-12 text-center text-sm text-slate-400">Belum ada unit/instalasi yang mengirimkan data Satu Sehat pada periode ini.</div>
            </div>
        </div>
    </section>
</template>
