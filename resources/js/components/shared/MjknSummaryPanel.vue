<script setup>
import { computed, defineAsyncComponent, ref, watch } from 'vue';
import { BarsArrowDownIcon, BarsArrowUpIcon } from '@heroicons/vue/24/outline';

const VueApexCharts = defineAsyncComponent(() => import('vue3-apexcharts'));

const props = defineProps({
    mjkn: { type: Object, default: null },
    trendSeries: { type: Array, default: () => [] },
    trendCategories: { type: Array, default: () => [] },
    visibleTabs: { type: Array, default: () => ['taskid', 'poli', 'jenis', 'trend'] },
    defaultTab: { type: String, default: '' },
    title: { type: String, default: 'Laporan Penggunaan Mobile JKN (MJKN) & Task ID' },
    subtitle: { type: String, default: 'Ringkasan booking Mobile JKN (referensi_mobilejkn_bpjs) dan pengiriman Task ID 1–7 & 99 antrian online SIMRS Khanza.' },
    loading: { type: Boolean, default: false },
    detailHref: { type: String, default: '' },
});

const poliSort = ref('desc');

const taskIds = computed(() => props.mjkn?.taskIds || []);
const taskMax = computed(() => Math.max(1, ...taskIds.value.map((row) => Number(row.total || 0))));

const polis = computed(() => {
    const list = [...(props.mjkn?.byPoli || [])];
    const dir = poliSort.value === 'asc' ? 1 : -1;
    return list.sort((a, b) => (Number(a.total || 0) - Number(b.total || 0)) * dir || String(a.poli || '').localeCompare(String(b.poli || ''), 'id'));
});
const poliMax = computed(() => Math.max(1, ...polis.value.map((row) => Number(row.total || 0))));

const visitTypes = computed(() => props.mjkn?.visitTypes || []);
const visitTypeMax = computed(() => Math.max(1, ...visitTypes.value.map((row) => Number(row.total || 0))));

const hasTrendTab = computed(() => (props.trendCategories || []).length > 0 && (props.trendSeries || []).length > 0);
const hasTrendData = computed(() => (props.trendSeries || []).some((series) => (series.data || []).some((value) => Number(value) > 0)));
const showTaskIdCard = computed(() => (props.visibleTabs || []).includes('taskid'));

const tabs = computed(() => {
    const catalog = {
        taskid: ['taskid', 'Task ID Bridging (1-7 & 99)'],
        poli: ['poli', 'MJKN Per Poliklinik'],
        jenis: ['jenis', 'Jenis Kunjungan MJKN'],
        ...(hasTrendTab.value ? { trend: ['trend', 'Tren Pemanfaatan MJKN'] } : {}),
    };

    return (props.visibleTabs || []).map((key) => catalog[key]).filter(Boolean);
});

const resolveDefaultTab = () => {
    const availableKeys = tabs.value.map((tab) => tab[0]);
    if (props.defaultTab && availableKeys.includes(props.defaultTab)) {
        return props.defaultTab;
    }
    return availableKeys[0] || 'jenis';
};

const activeTab = ref(resolveDefaultTab());

watch(tabs, (nextTabs) => {
    const availableKeys = nextTabs.map((tab) => tab[0]);
    if (!availableKeys.includes(activeTab.value)) {
        activeTab.value = resolveDefaultTab();
    }
});

const trendChartOptions = computed(() => ({
    chart: { toolbar: { show: false }, zoom: { enabled: false }, fontFamily: 'inherit', foreColor: '#64748b', animations: { enabled: true, speed: 240, dynamicAnimation: { enabled: false } } },
    colors: ['#0d9488', '#10b981', '#f43f5e'],
    stroke: { curve: 'smooth', width: 3 },
    fill: { type: 'gradient', gradient: { opacityFrom: 0.3, opacityTo: 0.04, stops: [0, 90, 100] } },
    markers: { size: 4, hover: { size: 6 } },
    dataLabels: { enabled: true, offsetY: -8, formatter: (value) => Number(value).toLocaleString('id-ID'), style: { fontSize: '10px', fontWeight: 700 }, background: { enabled: true, borderRadius: 4, padding: 3, opacity: 0.88, borderWidth: 0 } },
    grid: { borderColor: '#e2e8f0', strokeDashArray: 4, padding: { top: 18 } },
    xaxis: { categories: props.trendCategories, labels: { style: { colors: '#94a3b8', fontSize: '10px' } } },
    yaxis: { min: 0, forceNiceScale: true, labels: { formatter: (value) => Math.round(value).toLocaleString('id-ID') } },
    legend: { position: 'top', horizontalAlign: 'right', fontSize: '11px' },
    tooltip: { shared: true, intersect: false, y: { formatter: (value) => `${Number(value).toLocaleString('id-ID')} pasien` } },
}));
</script>

<template>
    <section v-if="mjkn" class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <header class="flex flex-col gap-3 border-b border-slate-100 p-5 lg:flex-row lg:items-center lg:justify-between">
            <div>
                <p class="text-[10px] font-black uppercase tracking-wider text-emerald-600">Bridging BPJS · Mobile JKN &amp; Antrian Online</p>
                <h2 class="mt-1 text-xl font-bold text-slate-900">{{ title }}</h2>
                <p class="mt-1 text-xs text-slate-400">{{ subtitle }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button
                    v-for="tab in tabs"
                    :key="tab[0]"
                    type="button"
                    class="rounded-xl px-4 py-2 text-xs font-bold transition"
                    :class="activeTab === tab[0] ? 'bg-emerald-600 text-white shadow' : 'border border-slate-200 bg-slate-50 text-slate-500 hover:bg-slate-100'"
                    @click="activeTab = tab[0]"
                >
                    {{ tab[1] }}
                </button>
                <a
                    v-if="detailHref"
                    :href="detailHref"
                    class="rounded-xl border border-emerald-200 bg-emerald-50/70 px-3.5 py-2 text-xs font-bold text-emerald-700 transition hover:bg-emerald-100"
                >
                    Buka Rawat Jalan →
                </a>
            </div>
        </header>

        <div class="grid gap-3 border-b border-slate-100 bg-slate-50/70 p-4 sm:grid-cols-2 xl:grid-cols-4">
            <article class="rounded-xl bg-white p-4 shadow-xs">
                <small class="block text-[10px] font-bold uppercase text-slate-400">Total Booking MJKN</small>
                <strong class="mt-1 block text-2xl text-slate-900">{{ Number(mjkn.totalBooking || 0).toLocaleString('id-ID') }}</strong>
                <span class="mt-1 block text-[10px] text-slate-400">Check-in {{ Number(mjkn.checkin || 0).toLocaleString('id-ID') }} · Belum {{ Number(mjkn.belum || 0).toLocaleString('id-ID') }}</span>
            </article>
            <article class="rounded-xl bg-white p-4 shadow-xs">
                <small class="block text-[10px] font-bold uppercase text-slate-400">Adopsi MJKN Rawat Jalan</small>
                <strong class="mt-1 block text-2xl text-emerald-700">{{ Number(mjkn.adoptionRate || 0).toLocaleString('id-ID', { maximumFractionDigits: 1 }) }}%</strong>
                <span class="mt-1 block text-[10px] text-slate-400">Check-in MJKN dari total kunjungan Ralan</span>
            </article>
            <article class="rounded-xl bg-white p-4 shadow-xs">
                <small class="block text-[10px] font-bold uppercase text-slate-400">Booking Batal MJKN</small>
                <strong class="mt-1 block text-2xl text-rose-600">{{ Number(mjkn.batal || 0).toLocaleString('id-ID') }}</strong>
                <span class="mt-1 block text-[10px] text-slate-400">Non-MJKN / Onsite: {{ Number(mjkn.onsite || 0).toLocaleString('id-ID') }}</span>
            </article>
            <article v-if="showTaskIdCard" class="rounded-xl bg-white p-4 shadow-xs">
                <small class="block text-[10px] font-bold uppercase text-slate-400">Cakupan Task ID Antrol</small>
                <strong class="mt-1 block text-2xl text-indigo-700">{{ Number(mjkn.taskCoverage || 0).toLocaleString('id-ID') }}</strong>
                <span class="mt-1 block text-[10px] text-slate-400">Selesai Task ID 7: {{ Number(mjkn.taskCompleted || 0).toLocaleString('id-ID') }}</span>
            </article>
            <article v-else class="rounded-xl bg-white p-4 shadow-xs">
                <small class="block text-[10px] font-bold uppercase text-slate-400">Non-MJKN / Onsite</small>
                <strong class="mt-1 block text-2xl text-indigo-700">{{ Number(mjkn.onsite || 0).toLocaleString('id-ID') }}</strong>
                <span class="mt-1 block text-[10px] text-slate-400">Kunjungan Rawat Jalan di luar check-in MJKN</span>
            </article>
        </div>

        <div v-if="loading" class="m-5 h-72 animate-pulse rounded-xl bg-slate-100"></div>

        <div v-else-if="activeTab === 'taskid'" class="divide-y divide-slate-100">
            <article v-for="task in taskIds" :key="task.code" class="grid grid-cols-[44px_minmax(0,1fr)_auto] items-center gap-3 px-5 py-3.5">
                <span class="grid h-8 w-11 place-items-center rounded-lg text-[10px] font-black" :class="task.code === '99' ? 'bg-rose-50 text-rose-700' : 'bg-emerald-50 text-emerald-700'">T{{ task.code }}</span>
                <div class="min-w-0">
                    <strong class="block truncate text-xs text-slate-800">{{ task.tahap }}</strong>
                    <p class="mt-0.5 text-[10px] text-slate-400">MJKN: {{ Number(task.mjkn || 0).toLocaleString('id-ID') }} · Non-MJKN / Onsite: {{ Number(task.non_mjkn || 0).toLocaleString('id-ID') }}</p>
                    <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-slate-100">
                        <i class="block h-full rounded-full" :class="task.code === '99' ? 'bg-rose-400' : 'bg-gradient-to-r from-emerald-500 to-teal-400'" :style="{ width: `${task.total > 0 ? Math.max(3, Number(task.total || 0) / taskMax * 100) : 0}%` }"></i>
                    </div>
                </div>
                <b class="text-sm text-slate-900">{{ Number(task.total || 0).toLocaleString('id-ID') }}</b>
            </article>
        </div>

        <div v-else-if="activeTab === 'poli'">
            <div class="flex items-center justify-between border-b border-slate-100 px-5 py-3">
                <span class="text-xs font-semibold text-slate-500">{{ polis.length }} poliklinik tercatat</span>
                <div class="inline-flex items-center rounded-xl bg-slate-100 p-1" role="group" aria-label="Urutan MJKN per poliklinik">
                    <button type="button" class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1 text-xs font-bold transition" :class="poliSort === 'desc' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500'" @click="poliSort = 'desc'"><BarsArrowDownIcon class="h-3.5 w-3.5" />DESC</button>
                    <button type="button" class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1 text-xs font-bold transition" :class="poliSort === 'asc' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500'" @click="poliSort = 'asc'"><BarsArrowUpIcon class="h-3.5 w-3.5" />ASC</button>
                </div>
            </div>
            <div class="max-h-[420px] divide-y divide-slate-100 overflow-auto">
                <article v-for="(row, index) in polis" :key="row.poli" class="grid grid-cols-[32px_minmax(0,1fr)_auto] items-center gap-3 px-5 py-3">
                    <span class="grid h-7 w-7 place-items-center rounded-lg bg-emerald-50 text-[10px] font-black text-emerald-700">{{ index + 1 }}</span>
                    <div class="min-w-0">
                        <strong class="block truncate text-xs text-slate-800">{{ row.poli }}</strong>
                        <p class="mt-0.5 text-[10px] text-slate-400">Check-in {{ Number(row.checkin || 0).toLocaleString('id-ID') }} · Belum {{ Number(row.belum || 0).toLocaleString('id-ID') }} · Batal {{ Number(row.batal || 0).toLocaleString('id-ID') }}</p>
                        <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-slate-100">
                            <i class="block h-full rounded-full bg-gradient-to-r from-emerald-500 to-teal-400" :style="{ width: `${Math.max(3, Number(row.total || 0) / poliMax * 100)}%` }"></i>
                        </div>
                    </div>
                    <b class="text-sm text-slate-900">{{ Number(row.total || 0).toLocaleString('id-ID') }}</b>
                </article>
                <div v-if="!polis.length" class="p-12 text-center text-sm text-slate-400">Belum ada data booking MJKN pada periode ini.</div>
            </div>
        </div>

        <div v-else-if="activeTab === 'jenis'" class="divide-y divide-slate-100">
            <article v-for="(row, index) in visitTypes" :key="row.label" class="grid grid-cols-[32px_minmax(0,1fr)_auto] items-center gap-3 px-5 py-3">
                <span class="grid h-7 w-7 place-items-center rounded-lg bg-teal-50 text-[10px] font-black text-teal-700">{{ index + 1 }}</span>
                <div class="min-w-0">
                    <strong class="block truncate text-xs text-slate-800">{{ row.label }}</strong>
                    <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-slate-100">
                        <i class="block h-full rounded-full bg-gradient-to-r from-teal-500 to-emerald-400" :style="{ width: `${Math.max(3, Number(row.total || 0) / visitTypeMax * 100)}%` }"></i>
                    </div>
                </div>
                <b class="text-sm text-slate-900">{{ Number(row.total || 0).toLocaleString('id-ID') }}</b>
            </article>
            <div v-if="!visitTypes.length" class="p-12 text-center text-sm text-slate-400">Belum ada data jenis kunjungan MJKN pada periode ini.</div>
        </div>

        <div v-else-if="activeTab === 'trend'" class="p-5">
            <VueApexCharts v-if="hasTrendData" type="area" height="330" :options="trendChartOptions" :series="trendSeries" />
            <div v-else class="grid h-64 place-items-center rounded-xl border border-dashed border-slate-200 bg-slate-50 text-center text-sm text-slate-400">Belum ada data tren pemanfaatan MJKN untuk periode yang dipilih.</div>
        </div>
    </section>
</template>
