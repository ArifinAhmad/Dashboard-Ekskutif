<script setup>
import { computed, defineAsyncComponent, ref } from 'vue';

const VueApexCharts = defineAsyncComponent(() => import('vue3-apexcharts'));

const props = defineProps({
    upp: { type: Object, default: null },
});

const activeTab = ref('followup');

const quarters = computed(() => props.upp?.quarters || []);
const mediaBreakdown = computed(() => (props.upp?.mediaBreakdown || []).filter((item) => Number(item.total || 0) > 0));
const hasData = computed(() => quarters.value.length > 0);
const summary = computed(() => props.upp?.summary || {});

const chartSeries = computed(() => {
    if (activeTab.value === 'destination') {
        return [
            { name: 'Pelayanan', data: quarters.value.map((q) => Number(q.destination_service || 0)) },
            { name: 'Penunjang', data: quarters.value.map((q) => Number(q.destination_support || 0)) },
            { name: 'Administrasi', data: quarters.value.map((q) => Number(q.destination_administration || 0)) },
        ];
    }
    if (activeTab.value === 'media') {
        return [
            { name: 'Jumlah Pengaduan', data: mediaBreakdown.value.map((m) => Number(m.total || 0)) },
        ];
    }
    return [
        { name: 'Jenis Pengaduan', data: quarters.value.map((q) => Number(q.complaint_type_total || 0)) },
        { name: 'Perlu Tindak Lanjut', data: quarters.value.map((q) => Number(q.follow_up_required || 0)) },
        { name: 'Dalam Proses', data: quarters.value.map((q) => Number(q.follow_up_processing || 0)) },
        { name: 'Selesai', data: quarters.value.map((q) => Number(q.follow_up_completed || 0)) },
    ];
});

const chartCategories = computed(() =>
    activeTab.value === 'media'
        ? mediaBreakdown.value.map((m) => m.label)
        : quarters.value.map((q) => q.label),
);

const chartOptions = computed(() => ({
    chart: { toolbar: { show: false }, zoom: { enabled: false }, fontFamily: 'inherit', foreColor: '#64748b', animations: { enabled: true, speed: 240, dynamicAnimation: { enabled: false } } },
    colors: activeTab.value === 'destination'
        ? ['#7c3aed', '#0ea5e9', '#f59e0b']
        : activeTab.value === 'media'
            ? ['#9333ea']
            : ['#7c3aed', '#f43f5e', '#f59e0b', '#10b981'],
    plotOptions: { bar: { borderRadius: 6, columnWidth: '52%' } },
    dataLabels: { enabled: true, formatter: (val) => Number(val || 0).toLocaleString('id-ID'), style: { fontSize: '10px', fontWeight: 700, colors: ['#334155'] } },
    grid: { borderColor: '#e2e8f0', strokeDashArray: 4 },
    xaxis: { categories: chartCategories.value, labels: { rotate: activeTab.value === 'media' ? -25 : 0, style: { colors: '#64748b', fontSize: '11px' } } },
    yaxis: { min: 0, forceNiceScale: true, labels: { formatter: (val) => Math.round(val).toLocaleString('id-ID') } },
    legend: { position: 'top', horizontalAlign: 'right', fontSize: '11px' },
    tooltip: { shared: true, intersect: false, y: { formatter: (val) => `${Number(val || 0).toLocaleString('id-ID')} pengaduan` } },
}));
</script>

<template>
    <section v-if="upp" class="overflow-hidden rounded-2xl bg-white shadow-sm">
        <header class="flex flex-col gap-3 border-b border-slate-100 p-5 lg:flex-row lg:items-center lg:justify-between">
            <div>
                <p class="text-[10px] font-black uppercase tracking-wider text-purple-600">Input Mutu · Unit Pengelolaan Pengaduan (UPP)</p>
                <h2 class="mt-1 text-xl font-bold text-slate-900">Grafik Pengaduan &amp; Tindak Lanjut UPP {{ upp.year }}</h2>
                <p class="mt-1 text-xs text-slate-400">Ringkasan triwulanan jenis pengaduan, tujuan unit, media kanal, dan penyelesaian tindak lanjut dari Input Mutu UPP.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button
                    v-for="tab in [['followup','Tindak Lanjut & Jenis'],['destination','Tujuan Unit'],['media','Media Pengaduan']]"
                    :key="tab[0]"
                    type="button"
                    class="rounded-xl px-3.5 py-2 text-xs font-bold transition"
                    :class="activeTab === tab[0] ? 'bg-purple-600 text-white shadow' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'"
                    @click="activeTab = tab[0]"
                >
                    {{ tab[1] }}
                </button>
                <a
                    v-if="upp.manageUrl"
                    :href="upp.manageUrl"
                    class="rounded-xl bg-purple-50 px-3.5 py-2 text-xs font-bold text-purple-700 transition hover:bg-purple-100"
                >
                    Kelola UPP →
                </a>
            </div>
        </header>

        <div class="grid gap-3 border-b border-slate-100 bg-slate-50/70 p-4 sm:grid-cols-2 xl:grid-cols-4">
            <article class="rounded-xl bg-white p-4 shadow-xs">
                <small class="block text-[10px] font-bold uppercase text-slate-400">Total Jenis Pengaduan</small>
                <strong class="mt-1 block text-2xl text-purple-700">{{ Number(summary.complaintTypes || 0).toLocaleString('id-ID') }}</strong>
                <span class="mt-1 block text-[10px] text-slate-400">Layanan, WBS, Gratifikasi, &amp; Benturan</span>
            </article>
            <article class="rounded-xl bg-white p-4 shadow-xs">
                <small class="block text-[10px] font-bold uppercase text-slate-400">Tujuan Unit Pengaduan</small>
                <strong class="mt-1 block text-2xl text-slate-900">{{ Number(summary.destinations || 0).toLocaleString('id-ID') }}</strong>
                <span class="mt-1 block text-[10px] text-slate-400">Pelayanan, Penunjang, &amp; Administrasi</span>
            </article>
            <article class="rounded-xl bg-white p-4 shadow-xs">
                <small class="block text-[10px] font-bold uppercase text-slate-400">Total Media Pengaduan</small>
                <strong class="mt-1 block text-2xl text-sky-700">{{ Number(summary.media || 0).toLocaleString('id-ID') }}</strong>
                <span class="mt-1 block text-[10px] text-slate-400">9 kanal pelaporan aktif</span>
            </article>
            <article class="rounded-xl bg-white p-4 shadow-xs">
                <small class="block text-[10px] font-bold uppercase text-slate-400">Selesai Ditindaklanjuti</small>
                <strong class="mt-1 block text-2xl text-emerald-700">{{ Number(summary.followUpCompleted || 0).toLocaleString('id-ID') }}</strong>
                <span class="mt-1 block text-[10px] text-slate-400">Penyelesaian {{ Number(summary.completionRate || 0).toLocaleString('id-ID', { maximumFractionDigits: 1 }) }}% dari {{ Number(summary.followUpRequired || 0).toLocaleString('id-ID') }}</span>
            </article>
        </div>

        <div class="p-5">
            <VueApexCharts
                v-if="hasData && chartCategories.length"
                :key="activeTab"
                type="bar"
                height="300"
                :options="chartOptions"
                :series="chartSeries"
            />
            <div v-else class="grid h-56 place-items-center rounded-xl border border-dashed border-slate-200 bg-slate-50 text-center text-sm text-slate-400">
                Belum ada data Unit Pengelolaan Pengaduan (UPP) untuk tahun {{ upp.year }}.
            </div>
        </div>
    </section>
</template>
