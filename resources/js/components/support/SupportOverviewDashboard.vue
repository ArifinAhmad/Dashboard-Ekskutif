<script setup>
import { computed, ref } from "vue";
import VueApexCharts from "vue3-apexcharts";
import {
    ArrowRightIcon,
    BeakerIcon,
    CalendarDaysIcon,
} from "@heroicons/vue/24/outline";
const props = defineProps({
    from: String,
    to: String,
    cards: Array,
    topMedicines: Array,
    showUrl: String,
});
const fromDate = ref(props.from);
const toDate = ref(props.to);
const selected = ref(
    Math.max(
        0,
        props.cards.findIndex((card) => card.available && card.topRows.length),
    ),
);
const available = computed(
    () => props.cards.filter((card) => card.available).length,
);
const apply = () => {
    window.location.assign(
        `${props.showUrl}?from=${fromDate.value}&to=${toDate.value}`,
    );
};
const color = (index) =>
    ["#0d9488", "#f59e0b", "#f43f5e", "#2563eb", "#7c3aed", "#0891b2"][
        index % 6
    ];
const active = computed(() => props.cards[selected.value] || null);
const chartSeries = computed(() => [
    {
        name: active.value?.chartTitle || "Jumlah",
        data: (active.value?.topRows || []).map((row) => Number(row.value || 0)),
    },
]);
const chartOptions = computed(() => ({
    chart: { toolbar: { show: false }, zoom: { enabled: false }, fontFamily: "inherit" },
    colors: [color(selected.value)],
    stroke: { curve: "smooth", width: 3 },
    fill: {
        type: "gradient",
        gradient: { opacityFrom: 0.4, opacityTo: 0.06, stops: [0, 90, 100] },
    },
    markers: { size: 5, hover: { size: 7 } },
    dataLabels: {
        enabled: true,
        offsetY: -8,
        formatter: (value) => formatValue(value),
        style: { fontSize: "9px", fontWeight: 700 },
        background: { enabled: true, borderRadius: 4, padding: 3, opacity: 0.88, borderWidth: 0 },
    },
    xaxis: {
        categories: (active.value?.topRows || []).map((row) => row.label),
        labels: { rotate: -35, trim: true, hideOverlappingLabels: true, style: { fontSize: "9px", colors: "#94a3b8" } },
    },
    yaxis: { min: 0, forceNiceScale: true, labels: { formatter: (value) => formatValue(value) } },
    grid: { borderColor: "#e2e8f0", strokeDashArray: 4, padding: { top: 18 } },
    tooltip: { shared: true, intersect: false, y: { formatter: (value) => formatValue(value) } },
    legend: { show: false },
}));
const formatValue = (value) =>
    active.value?.chartFormat === "currency"
        ? `Rp ${Number(value || 0).toLocaleString("id-ID")}`
        : Number(value || 0).toLocaleString("id-ID");
const maximum = computed(() =>
    Math.max(1, ...(active.value?.topRows || []).map((row) => Number(row.value || 0))),
);
const medicineMaximum = computed(() =>
    Math.max(1, ...(props.topMedicines || []).map((row) => Number(row.value || 0))),
);
</script>
<template>
    <div class="space-y-6">
        <section
            class="relative overflow-hidden rounded-3xl bg-gradient-to-r from-slate-900 via-teal-800 to-cyan-600 p-7 text-white shadow-xl"
        >
            <span class="text-[10px] font-black uppercase tracking-[.16em]"
                >Command Center Penunjang</span
            >
            <h1 class="mt-3 text-3xl font-bold md:text-4xl">
                Ringkasan Pelayanan Penunjang
            </h1>
            <p class="mt-2 max-w-3xl text-sm text-white/75">
                Pantau inventori farmasi, distribusi obat, laboratorium, dan
                radiologi dari satu dashboard.
            </p>
            <BeakerIcon
                class="absolute -bottom-10 right-8 h-48 w-48 text-white/10"
            />
        </section>
        <section
            class="flex flex-col gap-3 rounded-2xl bg-white p-4 shadow-sm lg:flex-row lg:items-end"
        >
            <label class="grid flex-1 gap-1 text-xs"
                >Dari<input
                    v-model="fromDate"
                    type="date"
                    class="h-11 rounded-xl border px-3" /></label
            ><label class="grid flex-1 gap-1 text-xs"
                >Sampai<input
                    v-model="toDate"
                    type="date"
                    class="h-11 rounded-xl border px-3" /></label
            ><button
                class="inline-flex h-11 items-center justify-center gap-2 rounded-xl bg-teal-600 px-5 text-xs font-bold text-white"
                @click="apply"
            >
                <CalendarDaysIcon class="h-4 w-4" />Tampilkan</button
            ><span
                class="rounded-xl bg-teal-50 px-4 py-3 text-xs font-bold text-teal-700"
                >{{ available }}/{{ cards.length }} sumber tersedia</span
            >
        </section>
        <section class="overflow-hidden rounded-2xl bg-white shadow-sm">
            <header class="p-5">
                <p class="text-[10px] font-black uppercase tracking-wider text-teal-600">Visualisasi Penunjang</p>
                <h2 class="mt-1 text-xl font-bold">Pilih menu untuk melihat grafik</h2>
                <div class="mt-4 flex flex-wrap gap-2">
                    <button
                        v-for="(card, index) in cards"
                        :key="`${card.module}-${card.report}-tab`"
                        class="rounded-xl px-4 py-2 text-xs font-bold transition"
                        :class="selected === index ? 'text-white shadow' : 'border bg-slate-50 text-slate-500'"
                        :style="selected === index ? { background: color(index) } : {}"
                        @click="selected = index"
                    >{{ card.label }}</button>
                </div>
            </header>
            <div v-if="active?.available && active.topRows.length" class="grid lg:grid-cols-[1.15fr_.85fr]">
                <div class="min-w-0 p-4">
                    <VueApexCharts type="area" height="400" :options="chartOptions" :series="chartSeries" />
                </div>
                <div class="max-h-[480px] divide-y overflow-auto">
                    <article v-for="(row, index) in active.topRows" :key="row.label" class="grid grid-cols-[30px_minmax(0,1fr)_auto] items-center gap-3 px-4 py-3">
                        <span class="grid h-7 w-7 place-items-center rounded-lg text-[10px] font-black text-white" :style="{ background: color(selected) }">{{ index + 1 }}</span>
                        <div class="min-w-0"><strong class="block truncate text-xs text-slate-700" :title="row.label">{{ row.label }}</strong><div class="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-100"><i class="block h-full rounded-full" :style="{ width: `${Math.max(3, Number(row.value || 0) / maximum * 100)}%`, background: color(selected) }"></i></div></div>
                        <b class="text-xs">{{ formatValue(row.value) }}</b>
                    </article>
                    <a :href="active.href" class="flex items-center justify-between px-5 py-4 text-xs font-bold text-teal-700">Buka Detail <ArrowRightIcon class="h-4 w-4" /></a>
                </div>
            </div>
            <div v-else class="grid h-72 place-items-center p-6 text-center text-sm text-slate-400">Data belum tersedia untuk divisualisasikan.</div>
        </section>
        <section class="overflow-hidden rounded-2xl bg-white shadow-sm">
            <header class="flex flex-col gap-2 p-5 sm:flex-row sm:items-end sm:justify-between">
                <div><p class="text-[10px] font-black uppercase tracking-wider text-teal-600">Distribusi Obat</p><h2 class="mt-1 text-xl font-bold">10 Obat Terbanyak Diberikan ke Pasien</h2><p class="mt-1 text-xs text-slate-400">Ranking berdasarkan total jumlah pemberian pada periode terpilih.</p></div>
                <a :href="cards.find(card => card.report === 'pemberian-obat')?.href" class="inline-flex items-center gap-2 rounded-xl border px-4 py-2.5 text-xs font-bold text-teal-700">Buka Laporan <ArrowRightIcon class="h-4 w-4" /></a>
            </header>
            <div v-if="topMedicines?.length" class="divide-y divide-slate-100">
                <article v-for="(row,index) in topMedicines" :key="row.label" class="grid grid-cols-[34px_minmax(0,1fr)_auto] items-center gap-3 px-5 py-3.5">
                    <span class="grid h-8 w-8 place-items-center rounded-xl bg-teal-50 text-[11px] font-black text-teal-700">{{ index + 1 }}</span>
                    <div class="min-w-0"><strong class="block truncate text-sm text-slate-700" :title="row.label">{{ row.label }}</strong><div class="mt-2 h-2 overflow-hidden rounded-full bg-slate-100"><i class="block h-full rounded-full bg-gradient-to-r from-teal-500 to-emerald-400 transition-all duration-500" :style="{ width: `${Math.max(3, Number(row.value || 0) / medicineMaximum * 100)}%` }"></i></div></div>
                    <b class="text-sm text-slate-900">{{ Number(row.value || 0).toLocaleString('id-ID') }}</b>
                </article>
            </div>
            <div v-else class="grid h-56 place-items-center p-6 text-center text-sm text-slate-400">Belum ada data pemberian obat pada periode ini.</div>
        </section>
    </div>
</template>
