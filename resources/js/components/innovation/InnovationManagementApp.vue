<script setup>
import { computed, defineAsyncComponent, onMounted, reactive, ref } from "vue";
import {
    ArrowDownTrayIcon,
    CheckCircleIcon,
    ExclamationTriangleIcon,
    MagnifyingGlassIcon,
    PencilSquareIcon,
    PlusIcon,
    SparklesIcon,
    TrashIcon,
    XMarkIcon,
} from "@heroicons/vue/24/outline";

const VueApexCharts = defineAsyncComponent(() => import("vue3-apexcharts"));

const props = defineProps({
    type: { type: String, required: true },
    title: { type: String, required: true },
    subtitle: { type: String, default: "" },
    selectedYear: { type: [Number, String, null], default: null },
    availableYears: { type: Array, default: () => [] },
    existingPeriods: { type: Array, default: () => [] },
    rows: { type: Array, default: () => [] },
    routes: { type: Object, required: true },
    csrf: { type: String, required: true },
    errors: { type: Array, default: () => [] },
    oldInput: { type: Object, default: () => ({}) },
    oldRecordId: { type: [String, Number, null], default: null },
});

const yearFilter = ref(props.selectedYear ? String(props.selectedYear) : "");
const searchQuery = ref("");
const modal = ref(null);
const selected = ref(null);
const deleteTarget = ref(null);

const currentYear = new Date().getFullYear();
const yearOptions = Array.from({ length: 12 }, (_, idx) => 2020 + idx);
const periodPresets = [
    "Tahunan",
    "JAN - JUNI",
    "JAN - JULI",
    "JAN - DES",
    "Semester 1",
    "Semester 2",
    "Triwulan 1",
    "Triwulan 2",
    "Triwulan 3",
    "Triwulan 4",
];

const ageFields = [
    { key: "usia_4_11", label: "Usia 4 - 11 Tahun", short: "4-11" },
    { key: "usia_12_16", label: "Usia 12 - 16 Tahun", short: "12-16" },
    { key: "usia_17_25", label: "Usia 17 - 25 Tahun", short: "17-25" },
    { key: "usia_26_35", label: "Usia 26 - 35 Tahun", short: "26-35" },
    { key: "usia_36_45", label: "Usia 36 - 45 Tahun", short: "36-45" },
    { key: "usia_46_55", label: "Usia 46 - 55 Tahun", short: "46-55" },
    { key: "usia_56_65", label: "Usia 56 - 65 Tahun", short: "56-65" },
];

const screeningFields = [
    { key: "skrining_depresi", label: "Depresi" },
    { key: "skrining_cemas", label: "Cemas" },
    { key: "skrining_somatik", label: "Somatik" },
    { key: "skrining_kognitif", label: "Kognitif" },
    { key: "skrining_energi", label: "Energi" },
    { key: "skrining_rbd", label: "RBD" },
    { key: "skrining_napza", label: "Napza" },
    { key: "skrining_psikotik", label: "Psikotik" },
    { key: "skrining_ptsd", label: "PTSD" },
    { key: "skrining_gme", label: "GME" },
];

const defaultFormState = () => ({
    tahun: props.selectedYear ? Number(props.selectedYear) : currentYear,
    periode: "Tahunan",
    jumlah_kegiatan: 0,
    jumlah_sasaran: 0,
    jk_perempuan: 0,
    jk_laki_laki: 0,
    usia_4_11: 0,
    usia_12_16: 0,
    usia_17_25: 0,
    usia_26_35: 0,
    usia_36_45: 0,
    usia_46_55: 0,
    usia_56_65: 0,
    skrining_depresi: 0,
    skrining_cemas: 0,
    skrining_somatik: 0,
    skrining_kognitif: 0,
    skrining_energi: 0,
    skrining_rbd: 0,
    skrining_napza: 0,
    skrining_psikotik: 0,
    skrining_ptsd: 0,
    skrining_gme: 0,
    jumlah_sekolah: null,
    total_siswa: 0,
    penggunaan_aplikasi: 0,
    penggunaan_pendaftaran_online: 0,
    penggunaan_lapor_budir: 0,
    total_produk_hukum: 0,
    total_pengakses: 0,
});

const form = reactive(defaultFormState());

const formatNumber = (value) => {
    if (value === null || value === undefined || value === "") return "-";
    return Number(value).toLocaleString("id-ID");
};

const formatInputMask = (value, nullable = false) => {
    if (value === null || value === undefined || value === "") {
        return nullable ? "" : "0";
    }
    return Number(value).toLocaleString("id-ID");
};

const parseMaskedInput = (raw, nullable = false) => {
    const digits = String(raw ?? "").replace(/[^\d]/g, "");
    if (digits === "") return nullable ? null : 0;
    return Number.parseInt(digits, 10);
};

const onMaskedInput = (field, event, nullable = false) => {
    const parsed = parseMaskedInput(event.target.value, nullable);
    form[field] = parsed;
    event.target.value = formatInputMask(parsed, nullable);
};

const filteredRows = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    if (!q) return props.rows;
    return props.rows.filter(
        (row) =>
            String(row.tahun).includes(q) ||
            String(row.periode || "").toLowerCase().includes(q) ||
            String(row.periodLabel || "").toLowerCase().includes(q),
    );
});

const sumField = (key) =>
    filteredRows.value.reduce((total, row) => total + (row[key] === null || row[key] === undefined ? 0 : Number(row[key])), 0);

const kpiCards = computed(() => {
    if (props.type === "pojok-healing") {
        const totalScreening = screeningFields.reduce((sum, item) => sum + sumField(item.key), 0);
        return [
            { label: "Total Periode Tercatat", value: filteredRows.value.length, tone: "text-slate-900" },
            { label: "Total Kegiatan", value: sumField("jumlah_kegiatan"), tone: "text-teal-700" },
            { label: "Total Sasaran", value: sumField("jumlah_sasaran"), tone: "text-indigo-700" },
            { label: "Total Indikasi Skrining", value: totalScreening, tone: "text-amber-600" },
        ];
    }
    if (props.type === "pgts") {
        return [
            { label: "Total Periode Tercatat", value: filteredRows.value.length, tone: "text-slate-900" },
            { label: "Total Sekolah Dilayani", value: sumField("jumlah_sekolah"), tone: "text-teal-700" },
            { label: "Total Siswa Dilayani", value: sumField("total_siswa"), tone: "text-indigo-700" },
        ];
    }
    if (props.type === "mutiara-sukma") {
        return [
            { label: "Total Periode Tercatat", value: filteredRows.value.length, tone: "text-slate-900" },
            { label: "Total Penggunaan Aplikasi", value: sumField("penggunaan_aplikasi"), tone: "text-teal-700" },
            { label: "Total Pendaftaran Online", value: sumField("penggunaan_pendaftaran_online"), tone: "text-indigo-700" },
        ];
    }
    if (props.type === "lapor-budir") {
        return [
            { label: "Total Periode Tercatat", value: filteredRows.value.length, tone: "text-slate-900" },
            { label: "Total Penggunaan Lapor Budir", value: sumField("penggunaan_lapor_budir"), tone: "text-teal-700" },
        ];
    }
    return [
        { label: "Total Periode Tercatat", value: filteredRows.value.length, tone: "text-slate-900" },
        { label: "Total Produk Hukum", value: sumField("total_produk_hukum"), tone: "text-teal-700" },
        { label: "Total Pengakses", value: sumField("total_pengakses"), tone: "text-indigo-700" },
    ];
});

const chartSeries = computed(() => {
    if (props.type === "pojok-healing") {
        return [
            { name: "Jumlah Sasaran", data: filteredRows.value.map((r) => Number(r.jumlah_sasaran || 0)) },
            { name: "Perempuan", data: filteredRows.value.map((r) => Number(r.jk_perempuan || 0)) },
            { name: "Laki-Laki", data: filteredRows.value.map((r) => Number(r.jk_laki_laki || 0)) },
        ];
    }
    if (props.type === "pgts") {
        return [
            { name: "Total Siswa", data: filteredRows.value.map((r) => Number(r.total_siswa || 0)) },
            { name: "Jumlah Sekolah", data: filteredRows.value.map((r) => Number(r.jumlah_sekolah || 0)) },
        ];
    }
    if (props.type === "mutiara-sukma") {
        return [
            { name: "Penggunaan Aplikasi", data: filteredRows.value.map((r) => Number(r.penggunaan_aplikasi || 0)) },
            { name: "Pendaftaran Online", data: filteredRows.value.map((r) => Number(r.penggunaan_pendaftaran_online || 0)) },
        ];
    }
    if (props.type === "lapor-budir") {
        return [
            { name: "Penggunaan Lapor Budir", data: filteredRows.value.map((r) => Number(r.penggunaan_lapor_budir || 0)) },
        ];
    }
    return [
        { name: "Total Pengakses", data: filteredRows.value.map((r) => Number(r.total_pengakses || 0)) },
        { name: "Total Produk Hukum", data: filteredRows.value.map((r) => Number(r.total_produk_hukum || 0)) },
    ];
});

const chartOptions = computed(() => ({
    chart: { toolbar: { show: false }, zoom: { enabled: false }, fontFamily: "inherit", foreColor: "#64748b", animations: { enabled: true, speed: 240, dynamicAnimation: { enabled: false } } },
    colors: ["#0d9488", "#6366f1", "#f59e0b"],
    plotOptions: { bar: { borderRadius: 6, columnWidth: "48%" } },
    dataLabels: { enabled: true, formatter: (val) => Number(val || 0).toLocaleString("id-ID"), style: { fontSize: "10px", fontWeight: 700, colors: ["#334155"] } },
    grid: { borderColor: "#e2e8f0", strokeDashArray: 4 },
    xaxis: { categories: filteredRows.value.map((r) => r.periodLabel), labels: { style: { colors: "#64748b", fontSize: "11px" } } },
    yaxis: { min: 0, forceNiceScale: true, labels: { formatter: (val) => Math.round(val).toLocaleString("id-ID") } },
    legend: { position: "top", horizontalAlign: "right", fontSize: "11px" },
    tooltip: { shared: true, intersect: false, y: { formatter: (val) => Number(val || 0).toLocaleString("id-ID") } },
}));

// Real-time Pojok Healing mathematical validation
const genderTotal = computed(() => Number(form.jk_perempuan || 0) + Number(form.jk_laki_laki || 0));
const genderValid = computed(() => props.type !== "pojok-healing" || genderTotal.value === Number(form.jumlah_sasaran || 0));
const ageTotal = computed(() => ageFields.reduce((sum, item) => sum + Number(form[item.key] || 0), 0));
const ageValid = computed(() => props.type !== "pojok-healing" || ageTotal.value === Number(form.jumlah_sasaran || 0));

const screeningSoftWarnings = computed(() => {
    if (props.type !== "pojok-healing") return [];
    const sasaran = Number(form.jumlah_sasaran || 0);
    return screeningFields
        .filter((item) => Number(form[item.key] || 0) > sasaran)
        .map((item) => `${item.label} (${formatNumber(form[item.key])})`);
});

const normalizedPeriod = computed(() => {
    const cleaned = String(form.periode || "").trim();
    return cleaned !== "" ? cleaned : "Tahunan";
});

const isDuplicatePeriod = computed(() => {
    const targetYear = Number(form.tahun);
    const targetPeriod = normalizedPeriod.value.toLowerCase();
    const editingId = modal.value === "edit" && selected.value ? Number(selected.value.id) : null;
    return (props.existingPeriods || []).some(
        (item) =>
            Number(item.tahun) === targetYear &&
            String(item.periode || "").trim().toLowerCase() === targetPeriod &&
            (editingId === null || Number(item.id) !== editingId),
    );
});

const canSubmit = computed(() => {
    if (!form.tahun || Number(form.tahun) < 2000 || Number(form.tahun) > 2100) return false;
    if (isDuplicatePeriod.value) return false;
    if (props.type === "pojok-healing" && (!genderValid.value || !ageValid.value)) return false;
    return true;
});

const open = (modeType, row = null) => {
    modal.value = modeType;
    selected.value = row;
    Object.assign(form, defaultFormState());
    if (row) {
        Object.keys(form).forEach((key) => {
            if (Object.prototype.hasOwnProperty.call(row, key)) {
                form[key] = row[key];
            }
        });
    }
};

const close = () => {
    modal.value = null;
    selected.value = null;
};

const applyYearFilter = () => {
    if (yearFilter.value) {
        window.location.assign(`${props.routes.index}?year=${encodeURIComponent(yearFilter.value)}`);
    } else {
        window.location.assign(props.routes.index);
    }
};

onMounted(() => {
    if (!props.errors?.length) return;
    const row = props.rows.find((item) => String(item.id) === String(props.oldRecordId));
    open(row ? "edit" : "create", row || null);
    if (props.oldInput) {
        Object.keys(form).forEach((key) => {
            if (props.oldInput[key] !== undefined) {
                if (key === "periode") {
                    form[key] = props.oldInput[key];
                } else if (key === "jumlah_sekolah" && (props.oldInput[key] === null || props.oldInput[key] === "")) {
                    form[key] = null;
                } else {
                    form[key] = parseMaskedInput(props.oldInput[key], key === "jumlah_sekolah");
                }
            }
        });
    }
});
</script>

<template>
    <div class="space-y-6">
        <section class="relative overflow-hidden rounded-3xl bg-gradient-to-r from-teal-700 via-emerald-600 to-cyan-600 p-7 text-white shadow-xl">
            <span class="rounded-full bg-white/15 px-3 py-1 text-[10px] font-black uppercase tracking-[.16em]">Input Data Inovasi</span>
            <h1 class="mt-3 text-3xl font-bold">{{ title }}</h1>
            <p class="mt-2 max-w-3xl text-sm text-white/85">{{ subtitle }}</p>
            <SparklesIcon class="absolute -bottom-8 right-8 h-44 w-44 text-white/10" />
        </section>

        <div v-if="errors?.length" class="rounded-2xl bg-rose-50 p-4 text-sm text-rose-700">
            <strong class="block font-bold">Validasi gagal:</strong>
            <ul class="mt-1 list-disc pl-5">
                <li v-for="(err, idx) in errors" :key="idx">{{ err }}</li>
            </ul>
        </div>

        <section class="flex flex-col gap-3 rounded-2xl bg-white p-4 shadow-sm lg:flex-row lg:items-end lg:justify-between">
            <div class="flex flex-wrap items-end gap-3">
                <label class="grid gap-1 text-xs font-semibold text-slate-600">
                    Filter Tahun
                    <select v-model="yearFilter" class="h-11 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800" @change="applyYearFilter">
                        <option value="">Semua Tahun</option>
                        <option v-for="y in availableYears" :key="y" :value="String(y)">{{ y }}</option>
                    </select>
                </label>
                <label class="grid gap-1 text-xs font-semibold text-slate-600">
                    Cari Tahun / Periode
                    <div class="flex h-11 items-center gap-2 rounded-xl border border-slate-200 px-3">
                        <MagnifyingGlassIcon class="h-4 w-4 text-slate-400" />
                        <input v-model="searchQuery" type="text" placeholder="Misal: 2026 atau JAN - JUNI" class="w-48 border-0 bg-transparent text-xs outline-none" />
                    </div>
                </label>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a :href="routes.exportExcel" class="inline-flex h-11 items-center gap-1.5 rounded-xl bg-emerald-50 px-4 text-xs font-bold text-emerald-700 transition hover:bg-emerald-100">
                    <ArrowDownTrayIcon class="h-4 w-4" />Export Excel
                </a>
                <a :href="routes.exportCsv" class="inline-flex h-11 items-center gap-1.5 rounded-xl bg-slate-100 px-4 text-xs font-bold text-slate-700 transition hover:bg-slate-200">
                    <ArrowDownTrayIcon class="h-4 w-4" />Export CSV
                </a>
                <button type="button" class="inline-flex h-11 items-center gap-2 rounded-xl bg-teal-600 px-4 text-xs font-bold text-white shadow-sm transition hover:bg-teal-700" @click="open('create')">
                    <PlusIcon class="h-4 w-4" />Tambah Data
                </button>
            </div>
        </section>

        <section class="grid gap-4 sm:grid-cols-2" :class="kpiCards.length === 4 ? 'xl:grid-cols-4' : kpiCards.length === 3 ? 'xl:grid-cols-3' : 'xl:grid-cols-2'">
            <article v-for="card in kpiCards" :key="card.label" class="rounded-2xl bg-white p-5 shadow-sm">
                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">{{ card.label }}</span>
                <strong class="mt-2 block text-3xl" :class="card.tone">{{ formatNumber(card.value) }}</strong>
            </article>
        </section>

        <section v-if="filteredRows.length" class="rounded-2xl bg-white p-5 shadow-sm">
            <div class="mb-3">
                <p class="text-[10px] font-black uppercase tracking-wider text-teal-600">Visualisasi Capaian</p>
                <h2 class="mt-1 text-lg font-bold text-slate-900">Grafik Perkembangan {{ title }}</h2>
            </div>
            <VueApexCharts type="bar" height="290" :options="chartOptions" :series="chartSeries" />
        </section>

        <section class="overflow-hidden rounded-2xl bg-white shadow-sm">
            <header class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
                <div>
                    <p class="text-[10px] font-black uppercase tracking-wider text-teal-600">Tabel Rekapitulasi</p>
                    <h2 class="mt-0.5 text-lg font-bold text-slate-900">{{ title }}</h2>
                </div>
                <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-600">{{ filteredRows.length }} baris</span>
            </header>

            <div class="overflow-x-auto">
                <!-- TABLE 1: POJOK HEALING (Spreadsheet grouped header) -->
                <table v-if="type === 'pojok-healing'" class="w-full min-w-[1650px] text-left text-xs">
                    <thead class="bg-slate-50 text-[11px] font-bold text-slate-700">
                        <tr>
                            <th rowspan="2" class="border-b border-r border-slate-200 px-3 py-2.5 text-center">NO</th>
                            <th rowspan="2" class="border-b border-r border-slate-200 px-3 py-2.5">TAHUN / PERIODE</th>
                            <th rowspan="2" class="border-b border-r border-slate-200 px-3 py-2.5 text-right">JML KEGIATAN</th>
                            <th rowspan="2" class="border-b border-r border-slate-200 px-3 py-2.5 text-right">JML SASARAN</th>
                            <th colspan="2" class="border-b border-r border-slate-200 bg-teal-50/70 px-3 py-2 text-center text-teal-800">JENIS KELAMIN</th>
                            <th colspan="7" class="border-b border-r border-slate-200 bg-indigo-50/70 px-3 py-2 text-center text-indigo-800">KELOMPOK USIA (TAHUN)</th>
                            <th colspan="10" class="border-b border-r border-slate-200 bg-amber-50/70 px-3 py-2 text-center text-amber-800">HASIL SKRINING KESEHATAN JIWA</th>
                            <th rowspan="2" class="border-b border-slate-200 px-3 py-2.5 text-center">AKSI</th>
                        </tr>
                        <tr>
                            <th class="border-b border-r border-slate-200 bg-teal-50/40 px-2.5 py-2 text-right">P</th>
                            <th class="border-b border-r border-slate-200 bg-teal-50/40 px-2.5 py-2 text-right">L</th>
                            <th v-for="age in ageFields" :key="age.key" class="border-b border-r border-slate-200 bg-indigo-50/40 px-2.5 py-2 text-right">{{ age.short }}</th>
                            <th v-for="scr in screeningFields" :key="scr.key" class="border-b border-r border-slate-200 bg-amber-50/40 px-2.5 py-2 text-right">{{ scr.label }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(row, index) in filteredRows" :key="row.id" class="border-t border-slate-100 hover:bg-slate-50/60">
                            <td class="px-3 py-2.5 text-center font-semibold text-slate-500">{{ index + 1 }}</td>
                            <td class="px-3 py-2.5 font-bold text-slate-800">
                                {{ row.tahun }}
                                <span class="ml-1 rounded-md bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold text-slate-600">{{ row.periode }}</span>
                            </td>
                            <td class="px-3 py-2.5 text-right font-semibold">{{ formatNumber(row.jumlah_kegiatan) }}</td>
                            <td class="px-3 py-2.5 text-right font-bold text-slate-900">{{ formatNumber(row.jumlah_sasaran) }}</td>
                            <td class="px-2.5 py-2.5 text-right">{{ formatNumber(row.jk_perempuan) }}</td>
                            <td class="px-2.5 py-2.5 text-right">{{ formatNumber(row.jk_laki_laki) }}</td>
                            <td v-for="age in ageFields" :key="age.key" class="px-2.5 py-2.5 text-right">{{ formatNumber(row[age.key]) }}</td>
                            <td v-for="scr in screeningFields" :key="scr.key" class="px-2.5 py-2.5 text-right">{{ formatNumber(row[scr.key]) }}</td>
                            <td class="px-3 py-2.5">
                                <div class="flex justify-center gap-1.5">
                                    <button type="button" class="rounded-lg bg-slate-100 p-2 text-slate-600 hover:bg-slate-200" title="Edit" @click="open('edit', row)"><PencilSquareIcon class="h-4 w-4" /></button>
                                    <button type="button" class="rounded-lg bg-rose-50 p-2 text-rose-600 hover:bg-rose-100" title="Hapus" @click="deleteTarget = row"><TrashIcon class="h-4 w-4" /></button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!filteredRows.length">
                            <td colspan="24" class="px-4 py-14 text-center text-slate-400">Belum ada data Inovasi Pojok Healing. Klik <b>Tambah Data</b> untuk mulai mencatat.</td>
                        </tr>
                    </tbody>
                    <tfoot v-if="filteredRows.length" class="border-t-2 border-slate-200 bg-slate-50 font-bold text-slate-900">
                        <tr>
                            <td colspan="2" class="px-3 py-2.5 text-right">TOTAL</td>
                            <td class="px-3 py-2.5 text-right">{{ formatNumber(sumField('jumlah_kegiatan')) }}</td>
                            <td class="px-3 py-2.5 text-right">{{ formatNumber(sumField('jumlah_sasaran')) }}</td>
                            <td class="px-2.5 py-2.5 text-right">{{ formatNumber(sumField('jk_perempuan')) }}</td>
                            <td class="px-2.5 py-2.5 text-right">{{ formatNumber(sumField('jk_laki_laki')) }}</td>
                            <td v-for="age in ageFields" :key="age.key" class="px-2.5 py-2.5 text-right">{{ formatNumber(sumField(age.key)) }}</td>
                            <td v-for="scr in screeningFields" :key="scr.key" class="px-2.5 py-2.5 text-right">{{ formatNumber(sumField(scr.key)) }}</td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>

                <!-- TABLE 2: PGTS -->
                <table v-else-if="type === 'pgts'" class="w-full min-w-[720px] text-left text-xs">
                    <thead class="bg-slate-50 font-bold text-slate-700">
                        <tr>
                            <th class="px-4 py-3 text-center">NO</th>
                            <th class="px-4 py-3">TAHUN / PERIODE</th>
                            <th class="px-4 py-3 text-right">JUMLAH SEKOLAH YANG DIBERIKAN LAYANAN</th>
                            <th class="px-4 py-3 text-right">TOTAL SISWA YANG DILAYANI</th>
                            <th class="px-4 py-3 text-center">AKSI</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(row, index) in filteredRows" :key="row.id" class="border-t border-slate-100 hover:bg-slate-50/60">
                            <td class="px-4 py-3 text-center font-semibold text-slate-500">{{ index + 1 }}</td>
                            <td class="px-4 py-3 font-bold text-slate-800">
                                {{ row.tahun }}
                                <span class="ml-1.5 rounded-md bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-600">{{ row.periode }}</span>
                            </td>
                            <td class="px-4 py-3 text-right font-semibold" :class="row.jumlah_sekolah === null ? 'text-slate-400' : 'text-slate-800'">
                                {{ row.jumlah_sekolah === null ? "—" : formatNumber(row.jumlah_sekolah) }}
                            </td>
                            <td class="px-4 py-3 text-right font-bold text-slate-900">{{ formatNumber(row.total_siswa) }}</td>
                            <td class="px-4 py-3">
                                <div class="flex justify-center gap-2">
                                    <button type="button" class="rounded-lg bg-slate-100 p-2 text-slate-600 hover:bg-slate-200" title="Edit" @click="open('edit', row)"><PencilSquareIcon class="h-4 w-4" /></button>
                                    <button type="button" class="rounded-lg bg-rose-50 p-2 text-rose-600 hover:bg-rose-100" title="Hapus" @click="deleteTarget = row"><TrashIcon class="h-4 w-4" /></button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!filteredRows.length">
                            <td colspan="5" class="px-4 py-14 text-center text-slate-400">Belum ada data PGTS tercatat.</td>
                        </tr>
                    </tbody>
                    <tfoot v-if="filteredRows.length" class="border-t-2 border-slate-200 bg-slate-50 font-bold text-slate-900">
                        <tr>
                            <td colspan="2" class="px-4 py-3 text-right">TOTAL</td>
                            <td class="px-4 py-3 text-right">{{ formatNumber(sumField('jumlah_sekolah')) }}</td>
                            <td class="px-4 py-3 text-right">{{ formatNumber(sumField('total_siswa')) }}</td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>

                <!-- TABLE 3: MUTIARA SUKMA -->
                <table v-else-if="type === 'mutiara-sukma'" class="w-full min-w-[720px] text-left text-xs">
                    <thead class="bg-slate-50 font-bold text-slate-700">
                        <tr>
                            <th class="px-4 py-3 text-center">NO</th>
                            <th class="px-4 py-3">TAHUN / PERIODE</th>
                            <th class="px-4 py-3 text-right">PENGGUNAAN APLIKASI MUTIARA SUKMA</th>
                            <th class="px-4 py-3 text-right">PENGGUNAAN FITUR PENDAFTARAN ONLINE</th>
                            <th class="px-4 py-3 text-center">AKSI</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(row, index) in filteredRows" :key="row.id" class="border-t border-slate-100 hover:bg-slate-50/60">
                            <td class="px-4 py-3 text-center font-semibold text-slate-500">{{ index + 1 }}</td>
                            <td class="px-4 py-3 font-bold text-slate-800">
                                {{ row.tahun }}
                                <span class="ml-1.5 rounded-md bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-600">{{ row.periode }}</span>
                            </td>
                            <td class="px-4 py-3 text-right font-bold text-slate-900">{{ formatNumber(row.penggunaan_aplikasi) }}</td>
                            <td class="px-4 py-3 text-right font-semibold text-teal-700">{{ formatNumber(row.penggunaan_pendaftaran_online) }}</td>
                            <td class="px-4 py-3">
                                <div class="flex justify-center gap-2">
                                    <button type="button" class="rounded-lg bg-slate-100 p-2 text-slate-600 hover:bg-slate-200" title="Edit" @click="open('edit', row)"><PencilSquareIcon class="h-4 w-4" /></button>
                                    <button type="button" class="rounded-lg bg-rose-50 p-2 text-rose-600 hover:bg-rose-100" title="Hapus" @click="deleteTarget = row"><TrashIcon class="h-4 w-4" /></button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!filteredRows.length">
                            <td colspan="5" class="px-4 py-14 text-center text-slate-400">Belum ada data Aplikasi Mutiara Sukma tercatat.</td>
                        </tr>
                    </tbody>
                    <tfoot v-if="filteredRows.length" class="border-t-2 border-slate-200 bg-slate-50 font-bold text-slate-900">
                        <tr>
                            <td colspan="2" class="px-4 py-3 text-right">TOTAL</td>
                            <td class="px-4 py-3 text-right">{{ formatNumber(sumField('penggunaan_aplikasi')) }}</td>
                            <td class="px-4 py-3 text-right">{{ formatNumber(sumField('penggunaan_pendaftaran_online')) }}</td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>

                <!-- TABLE 4: LAPOR BUDIR -->
                <table v-else-if="type === 'lapor-budir'" class="w-full min-w-[600px] text-left text-xs">
                    <thead class="bg-slate-50 font-bold text-slate-700">
                        <tr>
                            <th class="px-4 py-3 text-center">NO</th>
                            <th class="px-4 py-3">TAHUN / PERIODE</th>
                            <th class="px-4 py-3 text-right">PENGGUNAAN FITUR LAPOR BUDIR</th>
                            <th class="px-4 py-3 text-center">AKSI</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(row, index) in filteredRows" :key="row.id" class="border-t border-slate-100 hover:bg-slate-50/60">
                            <td class="px-4 py-3 text-center font-semibold text-slate-500">{{ index + 1 }}</td>
                            <td class="px-4 py-3 font-bold text-slate-800">
                                {{ row.tahun }}
                                <span class="ml-1.5 rounded-md bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-600">{{ row.periode }}</span>
                            </td>
                            <td class="px-4 py-3 text-right font-bold text-slate-900">{{ formatNumber(row.penggunaan_lapor_budir) }}</td>
                            <td class="px-4 py-3">
                                <div class="flex justify-center gap-2">
                                    <button type="button" class="rounded-lg bg-slate-100 p-2 text-slate-600 hover:bg-slate-200" title="Edit" @click="open('edit', row)"><PencilSquareIcon class="h-4 w-4" /></button>
                                    <button type="button" class="rounded-lg bg-rose-50 p-2 text-rose-600 hover:bg-rose-100" title="Hapus" @click="deleteTarget = row"><TrashIcon class="h-4 w-4" /></button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!filteredRows.length">
                            <td colspan="4" class="px-4 py-14 text-center text-slate-400">Belum ada data Fitur Lapor Budir tercatat.</td>
                        </tr>
                    </tbody>
                    <tfoot v-if="filteredRows.length" class="border-t-2 border-slate-200 bg-slate-50 font-bold text-slate-900">
                        <tr>
                            <td colspan="2" class="px-4 py-3 text-right">TOTAL</td>
                            <td class="px-4 py-3 text-right">{{ formatNumber(sumField('penggunaan_lapor_budir')) }}</td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>

                <!-- TABLE 5: SI DOIREG -->
                <table v-else class="w-full min-w-[680px] text-left text-xs">
                    <thead class="bg-slate-50 font-bold text-slate-700">
                        <tr>
                            <th class="px-4 py-3 text-center">NO</th>
                            <th class="px-4 py-3">TAHUN / PERIODE</th>
                            <th class="px-4 py-3 text-right">TOTAL PRODUK HUKUM</th>
                            <th class="px-4 py-3 text-right">TOTAL PENGAKSES</th>
                            <th class="px-4 py-3 text-center">AKSI</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(row, index) in filteredRows" :key="row.id" class="border-t border-slate-100 hover:bg-slate-50/60">
                            <td class="px-4 py-3 text-center font-semibold text-slate-500">{{ index + 1 }}</td>
                            <td class="px-4 py-3 font-bold text-slate-800">
                                {{ row.tahun }}
                                <span class="ml-1.5 rounded-md bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-600">{{ row.periode }}</span>
                            </td>
                            <td class="px-4 py-3 text-right font-semibold text-teal-700">{{ formatNumber(row.total_produk_hukum) }}</td>
                            <td class="px-4 py-3 text-right font-bold text-slate-900">{{ formatNumber(row.total_pengakses) }}</td>
                            <td class="px-4 py-3">
                                <div class="flex justify-center gap-2">
                                    <button type="button" class="rounded-lg bg-slate-100 p-2 text-slate-600 hover:bg-slate-200" title="Edit" @click="open('edit', row)"><PencilSquareIcon class="h-4 w-4" /></button>
                                    <button type="button" class="rounded-lg bg-rose-50 p-2 text-rose-600 hover:bg-rose-100" title="Hapus" @click="deleteTarget = row"><TrashIcon class="h-4 w-4" /></button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!filteredRows.length">
                            <td colspan="5" class="px-4 py-14 text-center text-slate-400">Belum ada data SI DOIREG tercatat.</td>
                        </tr>
                    </tbody>
                    <tfoot v-if="filteredRows.length" class="border-t-2 border-slate-200 bg-slate-50 font-bold text-slate-900">
                        <tr>
                            <td colspan="2" class="px-4 py-3 text-right">TOTAL</td>
                            <td class="px-4 py-3 text-right">{{ formatNumber(sumField('total_produk_hukum')) }}</td>
                            <td class="px-4 py-3 text-right">{{ formatNumber(sumField('total_pengakses')) }}</td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </section>

        <!-- CREATE / EDIT MODAL -->
        <div v-if="modal" class="fixed inset-0 z-[100] grid place-items-center bg-slate-950/45 p-4 backdrop-blur-xs" @click.self="close">
            <form
                :action="selected?.updateUrl || routes.store"
                method="POST"
                class="max-h-[92vh] w-full overflow-auto rounded-2xl bg-white shadow-2xl"
                :class="type === 'pojok-healing' ? 'max-w-4xl' : 'max-w-xl'"
            >
                <input type="hidden" name="_token" :value="csrf" />
                <input v-if="modal === 'edit'" type="hidden" name="_method" value="PUT" />
                <input v-if="modal === 'edit'" type="hidden" name="_record_id" :value="selected.id" />

                <header class="sticky top-0 z-10 flex items-center justify-between border-b border-slate-100 bg-white px-6 py-4">
                    <div>
                        <p class="text-[10px] font-black uppercase tracking-wider text-teal-600">Input Data Inovasi</p>
                        <h2 class="text-xl font-bold text-slate-900">{{ modal === "edit" ? "Edit" : "Tambah" }} {{ title }}</h2>
                    </div>
                    <button type="button" class="grid h-9 w-9 place-items-center rounded-xl bg-slate-100 text-slate-600 hover:bg-slate-200" @click="close">
                        <XMarkIcon class="h-5 w-5" />
                    </button>
                </header>

                <div class="space-y-5 p-6">
                    <!-- Duplicate warning -->
                    <div v-if="isDuplicatePeriod" class="flex items-start gap-2.5 rounded-xl bg-rose-50 p-3.5 text-xs text-rose-700">
                        <ExclamationTriangleIcon class="mt-0.5 h-4 w-4 shrink-0" />
                        <span>Data untuk Tahun <b>{{ form.tahun }}</b> periode <b>{{ normalizedPeriod }}</b> sudah tercatat di database. Disarankan gunakan tombol <b>Edit</b> pada baris yang sudah ada.</span>
                    </div>

                    <!-- Common Tahun & Periode -->
                    <fieldset class="rounded-2xl bg-slate-50/70 p-4">
                        <legend class="px-1 text-xs font-black uppercase tracking-wider text-teal-700">
                            {{ type === "pojok-healing" ? "Section 1: Data Umum & Sasaran" : "Identitas Periode & Capaian" }}
                        </legend>
                        <div class="mt-3 grid gap-4 sm:grid-cols-2">
                            <label class="grid gap-1 text-xs font-semibold text-slate-700">
                                Tahun (YYYY) <span class="text-rose-500">*</span>
                                <input v-model.number="form.tahun" name="tahun" type="number" min="2000" max="2100" list="innovation-year-list" required class="h-11 rounded-xl border border-slate-200 bg-white px-3 text-sm" />
                                <datalist id="innovation-year-list">
                                    <option v-for="y in yearOptions" :key="y" :value="y" />
                                </datalist>
                            </label>
                            <label class="grid gap-1 text-xs font-semibold text-slate-700">
                                Keterangan Periode <span class="font-normal text-slate-400">(opsional, default: Tahunan)</span>
                                <input v-model="form.periode" name="periode" type="text" maxlength="50" list="innovation-period-list" placeholder="Tahunan / JAN - JUNI" class="h-11 rounded-xl border border-slate-200 bg-white px-3 text-sm" />
                                <datalist id="innovation-period-list">
                                    <option v-for="preset in periodPresets" :key="preset" :value="preset" />
                                </datalist>
                            </label>

                            <!-- Form 1 Section 1 extra fields -->
                            <template v-if="type === 'pojok-healing'">
                                <label class="grid gap-1 text-xs font-semibold text-slate-700">
                                    Jumlah Kegiatan <span class="text-rose-500">*</span>
                                    <input type="text" inputmode="numeric" :value="formatInputMask(form.jumlah_kegiatan)" required class="h-11 rounded-xl border border-slate-200 bg-white px-3 text-right text-sm font-semibold" @input="onMaskedInput('jumlah_kegiatan', $event)" />
                                    <input type="hidden" name="jumlah_kegiatan" :value="form.jumlah_kegiatan" />
                                </label>
                                <label class="grid gap-1 text-xs font-semibold text-slate-700">
                                    Jumlah Sasaran <span class="text-rose-500">*</span>
                                    <input type="text" inputmode="numeric" :value="formatInputMask(form.jumlah_sasaran)" required class="h-11 rounded-xl border border-teal-300 bg-white px-3 text-right text-sm font-bold text-teal-800" @input="onMaskedInput('jumlah_sasaran', $event)" />
                                    <input type="hidden" name="jumlah_sasaran" :value="form.jumlah_sasaran" />
                                    <small class="text-[10px] font-normal text-slate-400">Menjadi acuan validasi Jenis Kelamin &amp; Kelompok Usia</small>
                                </label>
                            </template>

                            <!-- Form 2: PGTS -->
                            <template v-else-if="type === 'pgts'">
                                <label class="grid gap-1 text-xs font-semibold text-slate-700">
                                    Jumlah Sekolah yang Diberikan Layanan <span class="font-normal text-slate-400">(opsional / boleh kosong)</span>
                                    <input type="text" inputmode="numeric" :value="formatInputMask(form.jumlah_sekolah, true)" placeholder="Kosongkan jika tidak tersedia" class="h-11 rounded-xl border border-slate-200 bg-white px-3 text-right text-sm font-semibold" @input="onMaskedInput('jumlah_sekolah', $event, true)" />
                                    <input type="hidden" name="jumlah_sekolah" :value="form.jumlah_sekolah === null ? '' : form.jumlah_sekolah" />
                                </label>
                                <label class="grid gap-1 text-xs font-semibold text-slate-700">
                                    Total Siswa yang Dilayani <span class="text-rose-500">*</span>
                                    <input type="text" inputmode="numeric" :value="formatInputMask(form.total_siswa)" required class="h-11 rounded-xl border border-slate-200 bg-white px-3 text-right text-sm font-semibold" @input="onMaskedInput('total_siswa', $event)" />
                                    <input type="hidden" name="total_siswa" :value="form.total_siswa" />
                                </label>
                            </template>

                            <!-- Form 3: Mutiara Sukma -->
                            <template v-else-if="type === 'mutiara-sukma'">
                                <label class="grid gap-1 text-xs font-semibold text-slate-700">
                                    Penggunaan Aplikasi Mutiara Sukma <span class="text-rose-500">*</span>
                                    <input type="text" inputmode="numeric" :value="formatInputMask(form.penggunaan_aplikasi)" required class="h-11 rounded-xl border border-slate-200 bg-white px-3 text-right text-sm font-semibold" @input="onMaskedInput('penggunaan_aplikasi', $event)" />
                                    <input type="hidden" name="penggunaan_aplikasi" :value="form.penggunaan_aplikasi" />
                                </label>
                                <label class="grid gap-1 text-xs font-semibold text-slate-700">
                                    Penggunaan Fitur Pendaftaran Online <span class="text-rose-500">*</span>
                                    <input type="text" inputmode="numeric" :value="formatInputMask(form.penggunaan_pendaftaran_online)" required class="h-11 rounded-xl border border-slate-200 bg-white px-3 text-right text-sm font-semibold" @input="onMaskedInput('penggunaan_pendaftaran_online', $event)" />
                                    <input type="hidden" name="penggunaan_pendaftaran_online" :value="form.penggunaan_pendaftaran_online" />
                                </label>
                            </template>

                            <!-- Form 4: Lapor Budir -->
                            <template v-else-if="type === 'lapor-budir'">
                                <label class="grid gap-1 text-xs font-semibold text-slate-700 sm:col-span-2">
                                    Penggunaan Fitur Lapor Budir <span class="text-rose-500">*</span>
                                    <input type="text" inputmode="numeric" :value="formatInputMask(form.penggunaan_lapor_budir)" required class="h-11 rounded-xl border border-slate-200 bg-white px-3 text-right text-sm font-semibold" @input="onMaskedInput('penggunaan_lapor_budir', $event)" />
                                    <input type="hidden" name="penggunaan_lapor_budir" :value="form.penggunaan_lapor_budir" />
                                </label>
                            </template>

                            <!-- Form 5: SI DOIREG -->
                            <template v-else>
                                <label class="grid gap-1 text-xs font-semibold text-slate-700">
                                    Total Produk Hukum <span class="text-rose-500">*</span>
                                    <input type="text" inputmode="numeric" :value="formatInputMask(form.total_produk_hukum)" required class="h-11 rounded-xl border border-slate-200 bg-white px-3 text-right text-sm font-semibold" @input="onMaskedInput('total_produk_hukum', $event)" />
                                    <input type="hidden" name="total_produk_hukum" :value="form.total_produk_hukum" />
                                </label>
                                <label class="grid gap-1 text-xs font-semibold text-slate-700">
                                    Total Pengakses <span class="text-rose-500">*</span>
                                    <input type="text" inputmode="numeric" :value="formatInputMask(form.total_pengakses)" required class="h-11 rounded-xl border border-slate-200 bg-white px-3 text-right text-sm font-semibold" @input="onMaskedInput('total_pengakses', $event)" />
                                    <input type="hidden" name="total_pengakses" :value="form.total_pengakses" />
                                    <small class="text-[10px] font-normal text-slate-400">Masukkan bilangan bulat murni (format ribuan otomatis).</small>
                                </label>
                            </template>
                        </div>
                    </fieldset>

                    <!-- POJOK HEALING SECTIONS 2, 3, 4 -->
                    <template v-if="type === 'pojok-healing'">
                        <!-- Section 2: Jenis Kelamin -->
                        <fieldset class="rounded-2xl bg-slate-50/70 p-4">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <legend class="text-xs font-black uppercase tracking-wider text-teal-700">Section 2: Distribusi Jenis Kelamin</legend>
                                <span
                                    class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-[11px] font-bold"
                                    :class="genderValid ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-700'"
                                >
                                    <CheckCircleIcon v-if="genderValid" class="h-3.5 w-3.5" />
                                    <ExclamationTriangleIcon v-else class="h-3.5 w-3.5" />
                                    Total terisi: {{ formatNumber(genderTotal) }} / {{ formatNumber(form.jumlah_sasaran) }}
                                </span>
                            </div>
                            <div class="mt-3 grid gap-4 sm:grid-cols-2">
                                <label class="grid gap-1 text-xs font-semibold text-slate-700">
                                    Perempuan <span class="text-rose-500">*</span>
                                    <input type="text" inputmode="numeric" :value="formatInputMask(form.jk_perempuan)" required class="h-11 rounded-xl border border-slate-200 bg-white px-3 text-right text-sm font-semibold" @input="onMaskedInput('jk_perempuan', $event)" />
                                    <input type="hidden" name="jk_perempuan" :value="form.jk_perempuan" />
                                </label>
                                <label class="grid gap-1 text-xs font-semibold text-slate-700">
                                    Laki-Laki <span class="text-rose-500">*</span>
                                    <input type="text" inputmode="numeric" :value="formatInputMask(form.jk_laki_laki)" required class="h-11 rounded-xl border border-slate-200 bg-white px-3 text-right text-sm font-semibold" @input="onMaskedInput('jk_laki_laki', $event)" />
                                    <input type="hidden" name="jk_laki_laki" :value="form.jk_laki_laki" />
                                </label>
                            </div>
                        </fieldset>

                        <!-- Section 3: Kelompok Usia -->
                        <fieldset class="rounded-2xl bg-slate-50/70 p-4">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <legend class="text-xs font-black uppercase tracking-wider text-indigo-700">Section 3: Distribusi Kelompok Usia</legend>
                                <span
                                    class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-[11px] font-bold"
                                    :class="ageValid ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-700'"
                                >
                                    <CheckCircleIcon v-if="ageValid" class="h-3.5 w-3.5" />
                                    <ExclamationTriangleIcon v-else class="h-3.5 w-3.5" />
                                    Total terisi: {{ formatNumber(ageTotal) }} / {{ formatNumber(form.jumlah_sasaran) }}
                                </span>
                            </div>
                            <div class="mt-3 grid gap-3 sm:grid-cols-3 lg:grid-cols-4">
                                <label v-for="age in ageFields" :key="age.key" class="grid gap-1 text-xs font-semibold text-slate-700">
                                    {{ age.label }}
                                    <input type="text" inputmode="numeric" :value="formatInputMask(form[age.key])" required class="h-10 rounded-xl border border-slate-200 bg-white px-3 text-right text-sm font-semibold" @input="onMaskedInput(age.key, $event)" />
                                    <input type="hidden" :name="age.key" :value="form[age.key]" />
                                </label>
                            </div>
                        </fieldset>

                        <!-- Section 4: Hasil Skrining -->
                        <fieldset class="rounded-2xl bg-slate-50/70 p-4">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <legend class="text-xs font-black uppercase tracking-wider text-amber-700">Section 4: Hasil Skrining Kesehatan Jiwa (Multi-Indikasi)</legend>
                                <span class="text-[11px] text-slate-500">1 sasaran dapat memiliki lebih dari 1 gejala</span>
                            </div>
                            <div v-if="screeningSoftWarnings.length" class="mt-3 flex items-start gap-2 rounded-xl bg-amber-50 p-3 text-xs text-amber-800">
                                <ExclamationTriangleIcon class="mt-0.5 h-4 w-4 shrink-0 text-amber-600" />
                                <span><b>Perhatian (warning lunak):</b> Nilai parameter {{ screeningSoftWarnings.join(", ") }} melebihi Jumlah Sasaran ({{ formatNumber(form.jumlah_sasaran) }}). Mohon pastikan angka sudah benar sebelum menyimpan.</span>
                            </div>
                            <div class="mt-3 grid gap-3 sm:grid-cols-2 md:grid-cols-5">
                                <label v-for="scr in screeningFields" :key="scr.key" class="grid gap-1 text-xs font-semibold text-slate-700">
                                    {{ scr.label }}
                                    <input type="text" inputmode="numeric" :value="formatInputMask(form[scr.key])" required class="h-10 rounded-xl border border-slate-200 bg-white px-3 text-right text-sm font-semibold" :class="Number(form[scr.key] || 0) > Number(form.jumlah_sasaran || 0) ? 'border-amber-400 bg-amber-50/40' : ''" @input="onMaskedInput(scr.key, $event)" />
                                    <input type="hidden" :name="scr.key" :value="form[scr.key]" />
                                </label>
                            </div>
                        </fieldset>
                    </template>
                </div>

                <footer class="sticky bottom-0 flex items-center justify-between border-t border-slate-100 bg-white px-6 py-4">
                    <span v-if="type === 'pojok-healing' && (!genderValid || !ageValid)" class="text-xs font-semibold text-rose-600">
                        Samakan total Jenis Kelamin &amp; Kelompok Usia dengan Jumlah Sasaran untuk menyimpan.
                    </span>
                    <span v-else class="text-xs text-slate-400">Semua angka disimpan sebagai bilangan bulat murni.</span>
                    <div class="flex gap-2">
                        <button type="button" class="rounded-xl bg-slate-100 px-4 py-2.5 text-xs font-bold text-slate-700 hover:bg-slate-200" @click="close">Batal</button>
                        <button type="submit" :disabled="!canSubmit" class="rounded-xl bg-teal-600 px-5 py-2.5 text-xs font-bold text-white shadow-sm transition hover:bg-teal-700 disabled:cursor-not-allowed disabled:opacity-45">
                            Simpan Data
                        </button>
                    </div>
                </footer>
            </form>
        </div>

        <!-- DELETE CONFIRMATION MODAL -->
        <div v-if="deleteTarget" class="fixed inset-0 z-[110] grid place-items-center bg-slate-950/45 p-4 backdrop-blur-xs" @click.self="deleteTarget = null">
            <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl">
                <h3 class="text-lg font-bold text-slate-900">Hapus Data Inovasi?</h3>
                <p class="mt-2 text-xs text-slate-600">
                    Anda akan menghapus data <b>{{ title }}</b> untuk Tahun <b>{{ deleteTarget.tahun }}</b> periode <b>{{ deleteTarget.periode }}</b>. Tindakan ini tidak dapat dibatalkan.
                </p>
                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" class="rounded-xl bg-slate-100 px-4 py-2.5 text-xs font-bold text-slate-700 hover:bg-slate-200" @click="deleteTarget = null">Batal</button>
                    <form :action="deleteTarget.deleteUrl" method="POST">
                        <input type="hidden" name="_token" :value="csrf" />
                        <input type="hidden" name="_method" value="DELETE" />
                        <button type="submit" class="rounded-xl bg-rose-600 px-4 py-2.5 text-xs font-bold text-white hover:bg-rose-700">Ya, Hapus</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</template>
