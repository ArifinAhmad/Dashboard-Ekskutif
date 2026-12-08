<script setup>
import { computed, defineAsyncComponent, ref } from 'vue';

const VueApexCharts = defineAsyncComponent(() => import('vue3-apexcharts'));

const props = defineProps({
    innovations: { type: Object, default: null },
});

const modules = computed(() => props.innovations?.modules || []);
const initialSlug = computed(() => {
    const withData = modules.value.find((m) => (m.categories || []).length > 0);
    return withData?.slug || modules.value[0]?.slug || 'pojok-healing';
});
const activeSlug = ref(initialSlug.value);
const activeModule = computed(() => modules.value.find((m) => m.slug === activeSlug.value) || modules.value[0] || null);
const hasActiveChartData = computed(() => Boolean(activeModule.value?.categories?.length));

const chartOptions = computed(() => ({
    chart: { toolbar: { show: false }, zoom: { enabled: false }, fontFamily: 'inherit', foreColor: '#64748b', animations: { enabled: true, speed: 240, dynamicAnimation: { enabled: false } } },
    colors: ['#0d9488', '#6366f1', '#f59e0b'],
    plotOptions: { bar: { borderRadius: 6, columnWidth: '48%' } },
    dataLabels: { enabled: true, formatter: (val) => Number(val || 0).toLocaleString('id-ID'), style: { fontSize: '10px', fontWeight: 700, colors: ['#334155'] } },
    grid: { borderColor: '#e2e8f0', strokeDashArray: 4 },
    xaxis: { categories: activeModule.value?.categories || [], labels: { style: { colors: '#64748b', fontSize: '11px' } } },
    yaxis: { min: 0, forceNiceScale: true, labels: { formatter: (val) => Math.round(val).toLocaleString('id-ID') } },
    legend: { position: 'top', horizontalAlign: 'right', fontSize: '11px' },
    tooltip: { shared: true, intersect: false, y: { formatter: (val) => Number(val || 0).toLocaleString('id-ID') } },
}));
</script>

<template>
    <section v-if="innovations && modules.length" class="overflow-hidden rounded-2xl bg-white shadow-sm">
        <header class="flex flex-col gap-3 border-b border-slate-100 p-5 lg:flex-row lg:items-center lg:justify-between">
            <div>
                <p class="text-[10px] font-black uppercase tracking-wider text-teal-600">Input Data Inovasi</p>
                <h2 class="mt-1 text-xl font-bold text-slate-900">Grafik &amp; Informasi Pemanfaatan Program Inovasi</h2>
                <p class="mt-1 text-xs text-slate-400">Capaian 5 program inovasi (Pojok Healing, PGTS, Mutiara Sukma, Lapor Budir, &amp; SI DOIREG) dari hasil input data inovasi.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a
                    v-if="activeModule?.manageUrl || innovations.manageUrl"
                    :href="activeModule?.manageUrl || innovations.manageUrl"
                    class="rounded-xl bg-teal-50 px-4 py-2 text-xs font-bold text-teal-700 transition hover:bg-teal-100"
                >
                    Kelola {{ activeModule?.label || 'Inovasi' }} →
                </a>
            </div>
        </header>

        <div class="grid gap-3 border-b border-slate-100 bg-slate-50/70 p-4 sm:grid-cols-2 lg:grid-cols-5">
            <button
                v-for="mod in modules"
                :key="mod.slug"
                type="button"
                class="rounded-xl p-4 text-left transition"
                :class="activeSlug === mod.slug ? 'bg-teal-600 text-white shadow-md' : 'bg-white text-slate-800 shadow-xs hover:bg-teal-50/60'"
                @click="activeSlug = mod.slug"
            >
                <small class="block text-[10px] font-bold uppercase tracking-wider" :class="activeSlug === mod.slug ? 'text-white/80' : 'text-teal-600'">{{ mod.label }}</small>
                <strong class="mt-1.5 block text-2xl font-bold">{{ Number(mod.primaryValue || 0).toLocaleString('id-ID') }}</strong>
                <span class="mt-0.5 block text-[10px] font-semibold" :class="activeSlug === mod.slug ? 'text-white/90' : 'text-slate-500'">{{ mod.primaryMetric }}</span>
                <span class="mt-1 block truncate text-[10px]" :class="activeSlug === mod.slug ? 'text-white/75' : 'text-slate-400'" :title="mod.secondaryText">{{ mod.secondaryText }}</span>
            </button>
        </div>

        <div class="p-5">
            <div v-if="activeModule" class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 class="text-base font-bold text-slate-900">{{ activeModule.title }}</h3>
                    <p class="text-xs text-slate-400">{{ activeModule.categories?.length || 0 }} periode tercatat · {{ activeModule.secondaryText }}</p>
                </div>
            </div>
            <VueApexCharts
                v-if="hasActiveChartData"
                :key="activeModule.slug"
                type="bar"
                height="300"
                :options="chartOptions"
                :series="activeModule.series"
            />
            <div v-else class="grid h-56 place-items-center rounded-xl border border-dashed border-slate-200 bg-slate-50 text-center text-sm text-slate-400">
                Belum ada data input untuk {{ activeModule?.title || 'modul inovasi ini' }}.
            </div>
        </div>
    </section>
</template>
