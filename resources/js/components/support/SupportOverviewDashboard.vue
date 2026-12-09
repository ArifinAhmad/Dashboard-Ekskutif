<script setup>
import { computed, defineAsyncComponent, ref } from "vue";
import {
    ArrowPathIcon,
    ArrowRightIcon,
    BarsArrowDownIcon,
    BarsArrowUpIcon,
    BeakerIcon,
    CalendarDaysIcon,
} from "@heroicons/vue/24/outline";
import LoadingAlertBanner from "../shared/LoadingAlertBanner.vue";

const VueApexCharts = defineAsyncComponent(() => import("vue3-apexcharts"));
const props = defineProps({
    from: String,
    to: String,
    cards: { type: Array, default: () => [] },
    topMedicines: { type: Array, default: () => [] },
    cache: { type: Object, default: () => ({ store: "file", hit: false, stale: false }) },
    showUrl: String,
});
const fromDate = ref(props.from);
const toDate = ref(props.to);
const cardsState = ref(props.cards || []);
const topMedicinesState = ref(props.topMedicines || []);
const cacheMeta = ref(props.cache || { store: "file", hit: false, stale: false });
const loading = ref(false);
const errorMessage = ref("");
let activeController = null;

const selected = ref(
    Math.max(
        0,
        cardsState.value.findIndex((card) => card.available && card.topRows.length),
    ),
);
const available = computed(
    () => cardsState.value.filter((card) => card.available).length,
);

const cacheLabel = computed(() => {
    const store = String(cacheMeta.value?.store || "cache").toLowerCase();
    const engine = store === "redis" ? "Redis" : "Cache Lokal";
    if (cacheMeta.value?.stale) return `${engine} · Refresh Latar`;
    if (cacheMeta.value?.hit) return `${engine} · Instan`;
    return `${engine} · Tersimpan`;
});

const apply = async (refresh = false) => {
    const params = new URLSearchParams({ from: fromDate.value, to: toDate.value });
    if (refresh) params.set("refresh", "1");
    const requestUrl = `${props.showUrl}?${params}`;

    if (activeController) {
        activeController.abort();
    }
    activeController = new AbortController();
    loading.value = true;
    errorMessage.value = "";

    try {
        const response = await fetch(requestUrl, {
            headers: { Accept: "application/json", "X-Requested-With": "XMLHttpRequest" },
            credentials: "same-origin",
            signal: activeController.signal,
        });
        if (!response.ok) {
            throw new Error(`Gagal memuat data (${response.status})`);
        }
        const data = await response.json();
        fromDate.value = data.from || fromDate.value;
        toDate.value = data.to || toDate.value;
        cardsState.value = data.cards || [];
        topMedicinesState.value = data.topMedicines || [];
        cacheMeta.value = data.cache || { store: "file", hit: false, stale: false };

        if (!cardsState.value[selected.value]) {
            selected.value = Math.max(0, cardsState.value.findIndex((card) => card.available && card.topRows.length));
        }

        const cleanParams = new URLSearchParams({ from: fromDate.value, to: toDate.value });
        window.history.replaceState({}, "", `${props.showUrl}?${cleanParams}`);
    } catch (error) {
        if (error?.name === "AbortError") {
            return;
        }
        errorMessage.value = error?.message || "Gagal memuat data penunjang.";
    } finally {
        loading.value = false;
    }
};

const localDate = (date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}`;
const presetDates = (preset) => {
    const end = new Date();
    const endStr = localDate(end);
    if (preset === "today") return [endStr, endStr];
    if (preset === "week") {
        const start = new Date(end.getFullYear(), end.getMonth(), end.getDate() - 6);
        return [localDate(start), endStr];
    }
    if (preset === "month") {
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
const applyDayPreset = (days) => {
    const [start, end] = presetDates(days === 1 ? "today" : "week");
    fromDate.value = start;
    toDate.value = end;
    apply(false);
};
const applyCurrentMonthPreset = () => {
    const [start, end] = presetDates("month");
    fromDate.value = start;
    toDate.value = end;
    apply(false);
};
const applyMonthPreset = (months) => {
    const [start, end] = presetDates(months);
    fromDate.value = start;
    toDate.value = end;
    apply(false);
};
const color = (index) =>
    ["#0d9488", "#f59e0b", "#f43f5e", "#2563eb", "#7c3aed", "#0891b2"][
        index % 6
    ];
const active = computed(() => cardsState.value[selected.value] || null);
const activeKind = computed(() => active.value?.cardKind || "default");
const isDefecta = computed(() => activeKind.value === "darurat-stok");
const sortDirection = ref("desc");
const medicineSortDirection = ref("desc");

const sortedActiveRows = computed(() => {
    const dir = sortDirection.value === "asc" ? 1 : -1;
    return [...(active.value?.topRows || [])].sort((a, b) => {
        if (isDefecta.value) {
            const metricA = Number(a.kekurangan ?? a.value ?? 0);
            const metricB = Number(b.kekurangan ?? b.value ?? 0);
            return (metricA - metricB) * dir || (Number(a.value || 0) - Number(b.value || 0)) || String(a.label || "").localeCompare(String(b.label || ""), "id");
        }
        return (Number(a.value || 0) - Number(b.value || 0)) * dir || String(a.label || "").localeCompare(String(b.label || ""), "id");
    });
});
const sortedTopMedicines = computed(() => {
    const dir = medicineSortDirection.value === "asc" ? 1 : -1;
    return [...(topMedicinesState.value || [])].sort(
        (a, b) => (Number(a.value || 0) - Number(b.value || 0)) * dir || String(a.label || "").localeCompare(String(b.label || ""), "id"),
    );
});

const formatMetric = (value, format = "number") =>
    format === "currency"
        ? `Rp ${Math.round(Number(value || 0)).toLocaleString("id-ID")}`
        : Number(value || 0).toLocaleString("id-ID");

const formatValue = (value) => formatMetric(value, active.value?.chartFormat || "number");

const statusBadgeClass = (tone) => {
    if (tone === "danger") return "bg-rose-50 text-rose-700 border border-rose-200/80";
    if (tone === "warning") return "bg-amber-50 text-amber-700 border border-amber-200/80";
    return "bg-teal-50 text-teal-700 border border-teal-200/80";
};

const chartType = computed(() => (isDefecta.value || activeKind.value === "sisa-stok" || activeKind.value === "kedaluwarsa" ? "bar" : "area"));

const chartSeries = computed(() => {
    if (isDefecta.value) {
        return [
            { name: "Stok Saat Ini", data: sortedActiveRows.value.map((row) => Number(row.value || 0)) },
            { name: "Batas Minimal", data: sortedActiveRows.value.map((row) => Number(row.minimal || 0)) },
        ];
    }
    return [
        {
            name: active.value?.valueLabel || active.value?.chartTitle || "Jumlah",
            data: sortedActiveRows.value.map((row) => Number(row.value || 0)),
        },
    ];
});

const chartOptions = computed(() => {
    const base = {
        chart: { toolbar: { show: false }, zoom: { enabled: false }, fontFamily: "inherit", foreColor: "#64748b", animations: { enabled: false } },
        xaxis: {
            categories: sortedActiveRows.value.map((row) => row.label),
            labels: { rotate: -35, trim: true, hideOverlappingLabels: true, style: { fontSize: "9px", colors: "#94a3b8" } },
        },
        yaxis: { min: 0, forceNiceScale: true, labels: { formatter: (value) => formatValue(value) } },
        grid: { borderColor: "#e2e8f0", strokeDashArray: 4, padding: { top: 18 } },
    };

    if (isDefecta.value) {
        return {
            ...base,
            colors: ["#f43f5e", "#0d9488"],
            plotOptions: { bar: { borderRadius: 5, columnWidth: "56%" } },
            dataLabels: {
                enabled: true,
                offsetY: -6,
                formatter: (value) => Number(value || 0).toLocaleString("id-ID"),
                style: { fontSize: "9px", fontWeight: 700, colors: ["#334155"] },
            },
            legend: { show: true, position: "top", horizontalAlign: "right", fontSize: "11px" },
            tooltip: {
                shared: true,
                intersect: false,
                y: {
                    formatter: (value, { dataPointIndex }) => {
                        const row = sortedActiveRows.value[dataPointIndex];
                        const unit = row?.satuan ? ` ${row.satuan}` : "";
                        return `${Number(value || 0).toLocaleString("id-ID")}${unit}`;
                    },
                },
            },
        };
    }

    return {
        ...base,
        colors: [color(selected.value)],
        plotOptions: { bar: { borderRadius: 6, columnWidth: "50%" } },
        stroke: { curve: "smooth", width: chartType.value === "area" ? 3 : 0 },
        fill: chartType.value === "area"
            ? { type: "gradient", gradient: { opacityFrom: 0.4, opacityTo: 0.06, stops: [0, 90, 100] } }
            : { opacity: 0.92 },
        markers: { size: chartType.value === "area" ? 5 : 0, hover: { size: 7 } },
        dataLabels: {
            enabled: true,
            offsetY: -8,
            formatter: (value) => formatValue(value),
            style: { fontSize: "9px", fontWeight: 700 },
            background: { enabled: true, borderRadius: 4, padding: 3, opacity: 0.88, borderWidth: 0 },
        },
        tooltip: {
            shared: true,
            intersect: false,
            y: {
                formatter: (value, { dataPointIndex }) => {
                    const row = sortedActiveRows.value[dataPointIndex];
                    const main = formatValue(value) + (row?.satuan && active.value?.chartFormat !== "currency" ? ` ${row.satuan}` : "");
                    if (row?.secondaryValue !== undefined && row?.secondaryValue !== null) {
                        return `${main} · ${row.secondaryLabel || "Nilai"}: ${formatMetric(row.secondaryValue, row.secondaryFormat || "number")}`;
                    }
                    if (row?.status) {
                        return `${main} · ${row.status}`;
                    }
                    return main;
                },
            },
        },
        legend: { show: false },
    };
});

const maximum = computed(() => {
    if (isDefecta.value) {
        return Math.max(1, ...(active.value?.topRows || []).map((row) => Math.max(Number(row.minimal || 0), Number(row.value || 0))));
    }
    return Math.max(1, ...(active.value?.topRows || []).map((row) => Number(row.value || 0)));
});
const medicineMaximum = computed(() =>
    Math.max(1, ...(topMedicinesState.value || []).map((row) => Number(row.value || 0))),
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
                Pantau inventori farmasi, darurat stok, kedaluwarsa, distribusi obat, dan
                laboratorium dari satu dashboard.
            </p>
            <BeakerIcon
                class="absolute -bottom-10 right-8 h-48 w-48 text-white/10"
            />
        </section>
        <section
            class="space-y-3 rounded-2xl bg-white p-4 shadow-sm"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="rounded-xl border px-3.5 py-2 text-xs font-bold transition" :class="isPresetActive('today') ? 'border-teal-600 bg-teal-600 text-white shadow-xs' : 'border-slate-200 bg-slate-50 text-slate-600 hover:border-teal-400 hover:bg-teal-50 hover:text-teal-700'" :disabled="loading" @click="applyDayPreset(1)">Hari Ini</button>
                    <button type="button" class="rounded-xl border px-3.5 py-2 text-xs font-bold transition" :class="isPresetActive('week') ? 'border-teal-600 bg-teal-600 text-white shadow-xs' : 'border-slate-200 bg-slate-50 text-slate-600 hover:border-teal-400 hover:bg-teal-50 hover:text-teal-700'" :disabled="loading" @click="applyDayPreset(7)">Mingguan (7 Hari)</button>
                    <button type="button" class="rounded-xl border px-3.5 py-2 text-xs font-bold transition" :class="isPresetActive('month') ? 'border-teal-600 bg-teal-600 text-white shadow-xs' : 'border-slate-200 bg-slate-50 text-slate-600 hover:border-teal-400 hover:bg-teal-50 hover:text-teal-700'" :disabled="loading" @click="applyCurrentMonthPreset">Bulan Ini</button>
                    <button v-for="months in [3,6,9]" :key="months" type="button" class="rounded-xl border px-3.5 py-2 text-xs font-bold transition" :class="isPresetActive(months) ? 'border-teal-600 bg-teal-600 text-white shadow-xs' : 'border-slate-200 bg-slate-50 text-slate-600 hover:border-teal-400 hover:bg-teal-50 hover:text-teal-700'" :disabled="loading" @click="applyMonthPreset(months)">{{ months }} Bulan</button>
                </div>
                <span class="rounded-xl border border-emerald-200/80 bg-emerald-50 px-3 py-1.5 text-[11px] font-bold text-emerald-700">{{ cacheLabel }}</span>
            </div>
            <div class="flex flex-col gap-3 lg:flex-row lg:items-end">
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
                type="button"
                class="inline-flex h-11 items-center justify-center gap-2 rounded-xl bg-teal-600 px-5 text-xs font-bold text-white disabled:opacity-60"
                :disabled="loading"
                @click="apply(false)"
            >
                <CalendarDaysIcon class="h-4 w-4" />{{ loading ? 'Memuat...' : 'Tampilkan' }}</button
            ><button
                type="button"
                class="inline-flex h-11 items-center justify-center gap-2 rounded-xl bg-slate-900 px-4 text-xs font-bold text-white disabled:opacity-60"
                :disabled="loading"
                @click="apply(true)"
            >
                <ArrowPathIcon class="h-4 w-4" :class="loading ? 'animate-spin' : ''" />Perbarui</button
            ><span
                class="rounded-xl bg-teal-50 px-4 py-3 text-xs font-bold text-teal-700"
                >{{ available }}/{{ cardsState.length }} sumber tersedia</span
            >
            </div>
            <p v-if="errorMessage" class="rounded-xl bg-rose-50 px-3.5 py-2 text-xs font-semibold text-rose-700">{{ errorMessage }}</p>
        </section>

        <LoadingAlertBanner
            :visible="loading"
            title="Memuat Data Penunjang"
            :message="`Sedang mengambil data & grafik penunjang periode ${fromDate} s/d ${toDate}...`"
            tone="teal"
        />

        <section class="overflow-hidden rounded-2xl bg-white shadow-sm">
            <header class="border-b border-slate-100 p-5">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <p class="text-[10px] font-black uppercase tracking-wider text-teal-600">Visualisasi Penunjang</p>
                        <h2 class="mt-1 text-xl font-bold text-slate-900">{{ active?.chartTitle || 'Pilih menu untuk melihat grafik' }}</h2>
                    </div>
                    <div class="inline-flex items-center self-start rounded-xl bg-slate-100 p-1 sm:self-center" role="group" aria-label="Urutan data grafik">
                        <button type="button" class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-bold transition" :class="sortDirection === 'desc' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500'" @click="sortDirection = 'desc'"><BarsArrowDownIcon class="h-3.5 w-3.5" />DESC</button>
                        <button type="button" class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-bold transition" :class="sortDirection === 'asc' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500'" @click="sortDirection = 'asc'"><BarsArrowUpIcon class="h-3.5 w-3.5" />ASC</button>
                    </div>
                </div>
                <div class="mt-4 flex flex-wrap gap-2">
                    <button
                        v-for="(card, index) in cardsState"
                        :key="`${card.module}-${card.report}-tab`"
                        type="button"
                        class="rounded-xl px-4 py-2 text-xs font-bold transition"
                        :class="selected === index ? 'text-white shadow' : 'border bg-slate-50 text-slate-500 hover:bg-slate-100'"
                        :style="selected === index ? { background: color(index) } : {}"
                        @click="selected = index"
                    >{{ card.label }}</button>
                </div>
            </header>

            <div v-if="loading" class="m-5 h-80 animate-pulse rounded-xl bg-slate-100"></div>

            <template v-else>
            <div v-if="active?.available && active?.summary?.length" class="grid gap-3 border-b border-slate-100 bg-slate-50/70 p-4 sm:grid-cols-2 xl:grid-cols-4">
                <article v-for="item in active.summary" :key="item.label" class="rounded-xl bg-white p-3.5 shadow-xs">
                    <small class="block text-[10px] font-bold uppercase text-slate-400">{{ item.label }}</small>
                    <strong class="mt-1 block text-lg text-slate-900">{{ formatMetric(item.value, item.format) }}</strong>
                </article>
            </div>

            <div v-if="active?.available && sortedActiveRows.length" class="grid lg:grid-cols-[1.15fr_.85fr]">
                <div class="min-w-0 border-b border-slate-100 p-4 lg:border-b-0 lg:border-r">
                    <VueApexCharts :key="`${active.report}-${chartType}`" :type="chartType" height="400" :options="chartOptions" :series="chartSeries" />
                </div>
                <div class="max-h-[480px] divide-y divide-slate-100 overflow-auto">
                    <article
                        v-for="(row, index) in sortedActiveRows"
                        :key="`${active.report}-${row.label}-${index}`"
                        class="grid grid-cols-[30px_minmax(0,1fr)_auto] items-center gap-3 px-4 py-3"
                    >
                        <span class="grid h-7 w-7 place-items-center rounded-lg text-[10px] font-black text-white" :style="{ background: color(selected) }">{{ index + 1 }}</span>
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <strong class="truncate text-xs text-slate-800" :title="row.label">{{ row.label }}</strong>
                                <span v-if="row.status" class="rounded-full px-2 py-0.5 text-[9px] font-bold" :class="statusBadgeClass(row.statusTone)">{{ row.status }}</span>
                            </div>
                            <p v-if="row.subtitle" class="mt-0.5 truncate text-[10px] text-slate-400" :title="row.subtitle">{{ row.subtitle }}</p>
                            <p v-if="isDefecta" class="mt-0.5 text-[10px] font-medium text-slate-500">
                                Stok: <b class="text-rose-600">{{ Number(row.value || 0).toLocaleString('id-ID') }}</b>
                                / Min: <b class="text-slate-700">{{ Number(row.minimal || 0).toLocaleString('id-ID') }}</b>
                                <span v-if="row.satuan"> {{ row.satuan }}</span>
                                · Kurang: <b class="text-amber-700">{{ Number(row.kekurangan || 0).toLocaleString('id-ID') }}</b>
                            </p>
                            <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-slate-100">
                                <i
                                    class="block h-full rounded-full"
                                    :style="{
                                        width: `${isDefecta
                                            ? Math.min(100, Math.max(row.value > 0 ? 5 : 0, Number(row.value || 0) / Math.max(1, Number(row.minimal || 1)) * 100))
                                            : Math.max(3, Number(row.value || 0) / maximum * 100)}%`,
                                        background: isDefecta ? (row.statusTone === 'danger' ? '#f43f5e' : row.statusTone === 'warning' ? '#f59e0b' : '#0d9488') : color(selected),
                                    }"
                                ></i>
                            </div>
                        </div>
                        <div class="text-right">
                            <b class="block text-xs text-slate-900">
                                {{ formatValue(row.value) }}<span v-if="row.satuan && active.chartFormat !== 'currency'" class="ml-0.5 font-normal text-slate-400">{{ row.satuan }}</span>
                            </b>
                            <span v-if="isDefecta" class="block text-[10px] font-semibold text-rose-600">-{{ Number(row.kekurangan || 0).toLocaleString('id-ID') }}</span>
                            <span v-else-if="row.secondaryValue !== undefined && row.secondaryValue !== null" class="block text-[10px] text-slate-400">
                                {{ formatMetric(row.secondaryValue, row.secondaryFormat || 'number') }}
                            </span>
                        </div>
                    </article>
                    <a :href="active.href" class="flex items-center justify-between px-5 py-4 text-xs font-bold text-teal-700 hover:bg-teal-50/40">Buka Detail Submenu {{ active.label }} <ArrowRightIcon class="h-4 w-4" /></a>
                </div>
            </div>
            <div v-else class="grid h-72 place-items-center p-6 text-center text-sm text-slate-400">Data belum tersedia untuk divisualisasikan.</div>
            </template>
        </section>
        <section class="overflow-hidden rounded-2xl bg-white shadow-sm">
            <header class="flex flex-col gap-2 p-5 sm:flex-row sm:items-end sm:justify-between">
                <div><p class="text-[10px] font-black uppercase tracking-wider text-teal-600">Distribusi Obat</p><h2 class="mt-1 text-xl font-bold">10 Obat Terbanyak Diberikan ke Pasien</h2><p class="mt-1 text-xs text-slate-400">Ranking berdasarkan total jumlah pemberian pada periode terpilih.</p></div>
                <div class="flex flex-wrap items-center gap-2">
                    <div class="inline-flex items-center rounded-xl bg-slate-100 p-1" role="group" aria-label="Urutan 10 obat terbanyak">
                        <button type="button" class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-bold transition" :class="medicineSortDirection === 'desc' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500'" @click="medicineSortDirection = 'desc'"><BarsArrowDownIcon class="h-3.5 w-3.5" />DESC</button>
                        <button type="button" class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-bold transition" :class="medicineSortDirection === 'asc' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500'" @click="medicineSortDirection = 'asc'"><BarsArrowUpIcon class="h-3.5 w-3.5" />ASC</button>
                    </div>
                    <a :href="cardsState.find(card => card.report === 'pemberian-obat')?.href" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 px-4 py-2.5 text-xs font-bold text-teal-700">Buka Laporan <ArrowRightIcon class="h-4 w-4" /></a>
                </div>
            </header>
            <div v-if="sortedTopMedicines.length" class="divide-y divide-slate-100">
                <article v-for="(row,index) in sortedTopMedicines" :key="`${row.label}-${index}`" class="grid grid-cols-[34px_minmax(0,1fr)_auto] items-center gap-3 px-5 py-3.5">
                    <span class="grid h-8 w-8 place-items-center rounded-xl bg-teal-50 text-[11px] font-black text-teal-700">{{ index + 1 }}</span>
                    <div class="min-w-0">
                        <strong class="block truncate text-sm text-slate-800" :title="row.label">{{ row.label }}</strong>
                        <p v-if="row.subtitle" class="mt-0.5 truncate text-[10px] text-slate-400">{{ row.subtitle }}</p>
                        <div class="mt-2 h-2 overflow-hidden rounded-full bg-slate-100"><i class="block h-full rounded-full bg-gradient-to-r from-teal-500 to-emerald-400 transition-all duration-500" :style="{ width: `${Math.max(3, Number(row.value || 0) / medicineMaximum * 100)}%` }"></i></div>
                    </div>
                    <div class="text-right">
                        <b class="block text-sm text-slate-900">{{ Number(row.value || 0).toLocaleString('id-ID') }}<span v-if="row.satuan" class="ml-1 text-xs font-normal text-slate-400">{{ row.satuan }}</span></b>
                        <span v-if="row.secondaryValue !== undefined && row.secondaryValue !== null" class="block text-[10px] text-slate-400">{{ formatMetric(row.secondaryValue, row.secondaryFormat || 'currency') }}</span>
                    </div>
                </article>
            </div>
            <div v-else class="grid h-56 place-items-center p-6 text-center text-sm text-slate-400">Belum ada data pemberian obat pada periode ini.</div>
        </section>
    </div>
</template>
