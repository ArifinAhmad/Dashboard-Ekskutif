<script setup>
import axios from 'axios';
import { computed, defineAsyncComponent, nextTick, onBeforeUnmount, reactive, ref, watch } from 'vue';
import {
    ArrowPathIcon,
    ChatBubbleLeftRightIcon,
    CheckCircleIcon,
    ClockIcon,
    MegaphoneIcon,
    PencilSquareIcon,
    PlusIcon,
    TrashIcon,
    XMarkIcon,
} from '@heroicons/vue/24/outline';

const VueApexCharts = defineAsyncComponent(() => import('vue3-apexcharts'));

axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';
axios.defaults.headers.common['X-CSRF-TOKEN'] = document.querySelector('meta[name="csrf-token"]')?.content || '';
axios.defaults.headers.common.Accept = 'application/json';

const props = defineProps({
    initialYear: { type: Number, required: true },
    initialReports: { type: Array, default: () => [] },
    endpoints: { type: Object, required: true },
});

const groups = [
    { key: 'complaintType', badge: 'bg-teal-600', soft: 'bg-teal-50/70', number: 2, title: 'Berdasarkan Jenis Aduan', fields: [['service_complaints', 'Pengaduan Pelayanan'], ['whistleblowing_system', 'Whistle Blowing System'], ['gratification_control', 'Pengendalian Gratifikasi'], ['conflict_of_interest', 'Benturan Kepentingan']] },
    { key: 'destination', badge: 'bg-indigo-600', soft: 'bg-indigo-50/70', number: 3, title: 'Berdasarkan Tujuan Pengaduan', fields: [['destination_service', 'Bidang Pelayanan'], ['destination_support', 'Bidang Penunjang'], ['destination_administration', 'Bagian Tata Usaha']] },
    { key: 'media', badge: 'bg-amber-600', soft: 'bg-amber-50/70', number: 4, title: 'Berdasarkan Media Pengaduan', fields: [['media_suggestion_box', 'Kotak Saran'], ['media_direct', 'Langsung'], ['media_ppid_social', 'Medsos PPID'], ['media_upp_link', 'Link UPP'], ['media_whatsapp', 'Whatsapp'], ['media_jkn_mobile', 'APP JKN Mobile'], ['media_google_review', 'Google Review'], ['media_sp4n_lapor', 'SP4N LAPOR'], ['media_qr_wbs', 'QR WBS']] },
    { key: 'followUp', badge: 'bg-rose-600', soft: 'bg-rose-50/70', number: 5, title: 'Tindak Lanjut Pengaduan', fields: [['follow_up_required', 'Harus Ditindaklanjuti'], ['follow_up_processing', 'Sedang Diproses'], ['follow_up_completed', 'Selesai Ditindaklanjuti']] },
];
const detailFields = groups.flatMap((group) => group.fields.map(([name]) => name));
const emptyDetails = () => Object.fromEntries(detailFields.map((name) => [name, 0]));

const filter = reactive({ year: props.initialYear, quarter: '' });
const form = reactive({ year: props.initialYear, quarter: 1, ...emptyDetails() });
const reports = ref([...props.initialReports]);
const selectedId = ref(null);
const originalReport = ref(null);
const modalOpen = ref(false);
const isLoading = ref(false);
const isFiltering = ref(false);
const deletingId = ref(null);
const errors = reactive({});
const notification = reactive({ visible: false, type: 'success', message: '' });

let notificationTimer;
let lookupController;
let formLookupController;
let formLookupTimer;
let isPopulating = false;

const sumFields = (fields) => fields.reduce((sum, [name]) => sum + Math.max(0, Number(form[name]) || 0), 0);
const totals = computed(() => Object.fromEntries(groups.map((group) => [group.key, sumFields(group.fields)])));
const balanceValues = computed(() => [totals.value.complaintType, totals.value.destination, totals.value.media]);
const isBalanced = computed(() => new Set(balanceValues.value).size === 1);
const overallTotal = computed(() => totals.value.complaintType);
const balanceMessage = computed(() => isBalanced.value
    ? `Jenis Aduan, Tujuan, dan Media seimbang pada total ${balanceValues.value[0].toLocaleString('id-ID')}.`
    : `Total belum seimbang: Jenis Aduan ${totals.value.complaintType.toLocaleString('id-ID')} · Tujuan ${totals.value.destination.toLocaleString('id-ID')} · Media ${totals.value.media.toLocaleString('id-ID')}`);
const isEditing = computed(() => selectedId.value !== null);
const submitLabel = computed(() => isEditing.value ? 'Simpan Perubahan' : 'Simpan Data');
const reportTotal = (field) => reports.value.reduce((sum, report) => sum + Number(report[field] || 0), 0);

const summaryCards = computed(() => [
    { label: 'Total Pengaduan', value: reportTotal('complaint_type_total'), note: `Akumulasi ${reports.value.length} periode`, icon: ChatBubbleLeftRightIcon, tone: 'bg-purple-600' },
    { label: 'Selesai Ditindaklanjuti', value: reportTotal('follow_up_completed'), note: 'Pengaduan selesai', icon: CheckCircleIcon, tone: 'bg-emerald-600' },
    { label: 'Sedang Diproses', value: reportTotal('follow_up_processing'), note: 'Masih dalam proses', icon: ClockIcon, tone: 'bg-amber-500' },
    { label: 'Total Kanal Masuk', value: reportTotal('media_total'), note: 'Seluruh media pengaduan', icon: MegaphoneIcon, tone: 'bg-fuchsia-600' },
]);

const trendSeries = computed(() => [
    { name: 'Jenis Aduan', data: reports.value.map((report) => Number(report.complaint_type_total || 0)) },
    { name: 'Tujuan', data: reports.value.map((report) => Number(report.destination_total || 0)) },
    { name: 'Media', data: reports.value.map((report) => Number(report.media_total || 0)) },
    { name: 'Tindak Lanjut', data: reports.value.map((report) => Number(report.follow_up_total || 0)) },
]);

const trendOptions = computed(() => ({
    chart: { toolbar: { show: false }, zoom: { enabled: false }, fontFamily: 'inherit', foreColor: '#64748b', animations: { enabled: true, speed: 240, dynamicAnimation: { enabled: false } } },
    colors: ['#7c3aed', '#0d9488', '#f59e0b', '#f43f5e'],
    stroke: { curve: 'smooth', width: 3 },
    fill: { type: 'gradient', gradient: { opacityFrom: 0.28, opacityTo: 0.03, stops: [0, 90, 100] } },
    markers: { size: 4, hover: { size: 6 } },
    dataLabels: { enabled: false },
    grid: { borderColor: '#e2e8f0', strokeDashArray: 4 },
    xaxis: { categories: reports.value.map((report) => report.period_label), labels: { style: { colors: '#94a3b8', fontSize: '11px' } } },
    yaxis: { min: 0, labels: { formatter: (value) => Math.round(value).toLocaleString('id-ID') } },
    legend: { position: 'top', horizontalAlign: 'right', fontSize: '11px' },
    tooltip: { shared: true, y: { formatter: (value) => `${Number(value).toLocaleString('id-ID')} laporan` } },
}));

const mediaFields = groups.find((group) => group.key === 'media').fields;
const mediaSeries = computed(() => mediaFields.map(([field]) => reports.value.reduce((sum, report) => sum + Number(report[field] || 0), 0)));
const mediaOptions = computed(() => ({
    chart: { fontFamily: 'inherit', animations: { enabled: true, speed: 240, dynamicAnimation: { enabled: false } } },
    labels: mediaFields.map(([, label]) => label),
    colors: ['#7c3aed', '#0d9488', '#f59e0b', '#f43f5e', '#06b6d4', '#8b5cf6', '#84cc16', '#f97316', '#ec4899'],
    legend: { position: 'bottom', fontSize: '10px' },
    stroke: { width: 2, colors: ['#ffffff'] },
    dataLabels: { enabled: false },
    plotOptions: { pie: { donut: { size: '64%', labels: { show: true, total: { show: true, label: 'Total Media', formatter: () => mediaSeries.value.reduce((sum, value) => sum + value, 0).toLocaleString('id-ID') } } } } },
    tooltip: { y: { formatter: (value) => `${Number(value).toLocaleString('id-ID')} pengaduan` } },
}));

const endpointForUpdate = (id) => String(props.endpoints.update).replace('__ID__', id);
const endpointForDelete = (id) => String(props.endpoints.destroy).replace('__ID__', id);

const showNotification = (type, message) => {
    window.clearTimeout(notificationTimer);
    notification.type = type;
    notification.message = message;
    notification.visible = true;
    notificationTimer = window.setTimeout(() => { notification.visible = false; }, 5000);
};

const clearErrors = () => Object.keys(errors).forEach((key) => delete errors[key]);
const setErrors = (error) => {
    clearErrors();
    if (error.response?.status === 422) Object.assign(errors, error.response.data.errors || {});
    showNotification('error', error.response?.data?.message || 'Permintaan tidak dapat diproses. Silakan periksa kembali input.');
};

const resetForm = (year = filter.year, quarter = filter.quarter || 1) => {
    isPopulating = true;
    selectedId.value = null;
    originalReport.value = null;
    Object.assign(form, { year: Number(year), quarter: Number(quarter), ...emptyDetails() });
    clearErrors();
    nextTick(() => { isPopulating = false; });
};

const populateForm = (report) => {
    isPopulating = true;
    selectedId.value = report.id;
    originalReport.value = { ...report };
    Object.assign(form, { year: Number(report.year), quarter: Number(report.quarter) });
    detailFields.forEach((field) => { form[field] = Number(report[field]) || 0; });
    clearErrors();
    nextTick(() => { isPopulating = false; });
};

const openCreate = () => {
    resetForm();
    modalOpen.value = true;
};

const openEdit = async (report) => {
    populateForm(report);
    await nextTick();
    modalOpen.value = true;
};

const closeDialog = () => {
    modalOpen.value = false;
};

const loadReports = async ({ openSelected = false } = {}) => {
    lookupController?.abort();
    lookupController = new AbortController();
    isFiltering.value = true;
    try {
        const { data } = await axios.get(props.endpoints.data, {
            params: { year: filter.year, quarter: filter.quarter || undefined },
            signal: lookupController.signal,
        });
        reports.value = Array.isArray(data.reports) ? data.reports : [];
        if (openSelected && data.report) {
            populateForm(data.report);
            await nextTick();
            modalOpen.value = true;
        }
    } catch (error) {
        if (error.code !== 'ERR_CANCELED') setErrors(error);
    } finally {
        isFiltering.value = false;
    }
};

watch(() => [filter.year, filter.quarter], () => loadReports(), { flush: 'post' });
watch(() => [form.year, form.quarter], () => {
    if (isPopulating || !modalOpen.value || !form.year || !form.quarter) return;
    window.clearTimeout(formLookupTimer);
    formLookupTimer = window.setTimeout(async () => {
        formLookupController?.abort();
        formLookupController = new AbortController();
        try {
            const { data } = await axios.get(props.endpoints.data, {
                params: { year: form.year, quarter: form.quarter },
                signal: formLookupController.signal,
            });
            data.report ? populateForm(data.report) : resetForm(form.year, form.quarter);
        } catch (error) {
            if (error.code !== 'ERR_CANCELED') setErrors(error);
        }
    }, 250);
});

const submit = async () => {
    if (isLoading.value || !isBalanced.value) return;
    isLoading.value = true;
    clearErrors();
    const payload = Object.fromEntries(['year', 'quarter', ...detailFields].map((field) => [field, Number(form[field]) || 0]));
    try {
        const { data } = isEditing.value
            ? await axios.put(endpointForUpdate(selectedId.value), payload)
            : await axios.post(props.endpoints.store, payload);
        filter.year = Number(data.report?.year || form.year);
        filter.quarter = '';
        reports.value = Array.isArray(data.reports) ? data.reports : reports.value;
        showNotification('success', data.message || 'Data berhasil disimpan.');
        closeDialog();
        resetForm(data.report?.year || filter.year);
    } catch (error) {
        setErrors(error);
    } finally {
        isLoading.value = false;
    }
};

const remove = async (report) => {
    if (deletingId.value !== null || !window.confirm(`Hapus data ${report.period_label} ${report.year}?`)) return;
    deletingId.value = report.id;
    try {
        const { data } = await axios.delete(endpointForDelete(report.id));
        reports.value = Array.isArray(data.reports) ? data.reports : reports.value.filter((item) => item.id !== report.id);
        showNotification('success', data.message || 'Data berhasil dihapus.');
    } catch (error) {
        setErrors(error);
    } finally {
        deletingId.value = null;
    }
};

const errorFor = (field) => errors[field]?.[0] || '';
const formatNumber = (value) => new Intl.NumberFormat('id-ID').format(Number(value) || 0);
const sanitizeInteger = (field) => {
    const number = Number.parseInt(form[field], 10);
    form[field] = Number.isFinite(number) && number >= 0 ? number : 0;
};
const resetCurrent = () => {
    originalReport.value ? populateForm(originalReport.value) : resetForm(form.year, form.quarter);
};

onBeforeUnmount(() => {
    window.clearTimeout(notificationTimer);
    window.clearTimeout(formLookupTimer);
    lookupController?.abort();
    formLookupController?.abort();
});
</script>

<template>
    <div class="space-y-6">
        <section class="relative overflow-hidden rounded-3xl bg-gradient-to-r from-violet-800 via-purple-700 to-fuchsia-600 p-7 text-white shadow-xl">
            <div class="relative z-10 flex flex-col gap-5 sm:flex-row sm:items-center sm:justify-between">
                <div class="max-w-2xl">
                    <span class="rounded-full bg-white/15 px-3 py-1 text-[10px] font-black uppercase tracking-[.16em]">Input Mutu · Unit Pengelolaan Pengaduan</span>
                    <h1 class="mt-3 text-3xl font-bold tracking-tight">Unit Pengelolaan Pengaduan (UPP)</h1>
                    <p class="mt-2 text-sm text-white/80">Pantau kanal masuk, tindak lanjut pengaduan, dan konsistensi laporan triwulan tahun {{ filter.year }}.</p>
                </div>
                <button
                    type="button"
                    class="inline-flex items-center justify-center gap-2 self-start rounded-xl bg-white/15 px-5 py-3 text-xs font-bold text-white backdrop-blur transition hover:bg-white/25 sm:self-center"
                    @click="openCreate"
                >
                    <PlusIcon class="h-4 w-4" />
                    <span>Tambah Data</span>
                </button>
            </div>
            <ChatBubbleLeftRightIcon class="absolute -bottom-8 right-8 h-44 w-44 text-white/10" />
        </section>

        <form class="flex flex-col gap-3 rounded-2xl bg-white p-4 shadow-sm lg:flex-row lg:items-end lg:justify-between" @submit.prevent="loadReports()">
            <div class="flex flex-1 flex-wrap items-end gap-3">
                <label class="grid min-w-36 gap-1 text-xs font-semibold text-slate-600">
                    Tahun
                    <input v-model.number="filter.year" type="number" min="2000" max="2100" class="h-11 rounded-xl border border-slate-200 px-3 text-slate-800">
                </label>
                <label class="grid min-w-44 gap-1 text-xs font-semibold text-slate-600">
                    Triwulan
                    <select v-model="filter.quarter" class="h-11 rounded-xl border border-slate-200 bg-white px-3 text-slate-800">
                        <option value="">Semua Triwulan</option>
                        <option :value="1">Triwulan I</option>
                        <option :value="2">Triwulan II</option>
                        <option :value="3">Triwulan III</option>
                        <option :value="4">Triwulan IV</option>
                    </select>
                </label>
            </div>
            <div class="flex gap-2">
                <button
                    type="submit"
                    :disabled="isFiltering"
                    class="inline-flex h-11 items-center justify-center gap-2 rounded-xl bg-slate-100 px-4 text-xs font-bold text-slate-700 transition hover:bg-slate-200 disabled:opacity-50"
                >
                    <ArrowPathIcon class="h-4 w-4" :class="isFiltering ? 'animate-spin' : ''" />
                    <span>{{ isFiltering ? 'Memuat...' : 'Tampilkan' }}</span>
                </button>
                <button
                    type="button"
                    class="inline-flex h-11 items-center justify-center gap-2 rounded-xl bg-purple-600 px-4 text-xs font-bold text-white transition hover:bg-purple-700"
                    @click="openCreate"
                >
                    <PlusIcon class="h-4 w-4" />
                    <span>Tambah Data</span>
                </button>
            </div>
        </form>

        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <article v-for="card in summaryCards" :key="card.label" class="rounded-2xl bg-white p-5 shadow-sm">
                <span class="grid h-11 w-11 place-items-center rounded-xl text-white" :class="card.tone">
                    <component :is="card.icon" class="h-5 w-5" />
                </span>
                <p class="mt-4 text-[10px] font-bold uppercase tracking-wider text-slate-400">{{ card.label }}</p>
                <strong class="mt-1 block text-3xl text-slate-900">{{ formatNumber(card.value) }}</strong>
                <small class="mt-1 block text-[11px] text-slate-400">{{ card.note }}</small>
            </article>
        </section>

        <section class="grid gap-5 xl:grid-cols-[1.45fr_.55fr]">
            <article class="rounded-2xl bg-white p-5 shadow-sm">
                <div class="mb-4 flex items-center justify-between gap-2">
                    <div>
                        <p class="text-[10px] font-black uppercase tracking-wider text-purple-600">Tren Triwulan</p>
                        <h2 class="mt-1 text-lg font-bold text-slate-900">Pergerakan Laporan Pengaduan</h2>
                    </div>
                    <span class="rounded-full bg-purple-50 px-3 py-1 text-[10px] font-bold text-purple-700">{{ reports.length }} periode</span>
                </div>
                <div v-if="isFiltering" class="h-80 animate-pulse rounded-xl bg-slate-100"></div>
                <VueApexCharts v-else-if="reports.length" type="area" height="320" :options="trendOptions" :series="trendSeries" />
                <div v-else class="grid h-72 place-items-center text-sm text-slate-400">Belum ada data tren untuk tahun ini.</div>
            </article>

            <article class="rounded-2xl bg-white p-5 shadow-sm">
                <div class="mb-4">
                    <p class="text-[10px] font-black uppercase tracking-wider text-fuchsia-600">Komposisi Media</p>
                    <h2 class="mt-1 text-lg font-bold text-slate-900">Kanal Pengaduan</h2>
                </div>
                <div v-if="isFiltering" class="h-80 animate-pulse rounded-xl bg-slate-100"></div>
                <VueApexCharts v-else-if="mediaSeries.some(value => value > 0)" type="donut" height="320" :options="mediaOptions" :series="mediaSeries" />
                <div v-else class="grid h-72 place-items-center text-sm text-slate-400">Belum ada data media pengaduan.</div>
            </article>
        </section>

        <section class="overflow-hidden rounded-2xl bg-white shadow-sm">
            <header class="flex flex-col gap-2 border-b border-slate-100 p-5 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <p class="text-[10px] font-black uppercase tracking-wider text-purple-600">Daftar Data</p>
                    <h2 class="mt-1 text-lg font-bold text-slate-900">Data UPP {{ filter.year }}</h2>
                </div>
                <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-600">{{ reports.length }} data</span>
            </header>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[850px] text-left text-xs">
                    <thead class="bg-slate-50 text-slate-500">
                        <tr>
                            <th class="px-4 py-3">No.</th>
                            <th class="px-4 py-3">Tahun</th>
                            <th class="px-4 py-3">Periode</th>
                            <th class="px-4 py-3 text-center">Jenis Aduan</th>
                            <th class="px-4 py-3 text-center">Tujuan</th>
                            <th class="px-4 py-3 text-center">Media</th>
                            <th class="px-4 py-3 text-center">Tindak Lanjut</th>
                            <th class="px-4 py-3">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(report, index) in reports" :key="report.id" class="border-t border-slate-100 hover:bg-purple-50/30">
                            <td class="px-4 py-3 text-slate-400">{{ index + 1 }}</td>
                            <td class="px-4 py-3 font-semibold text-slate-700">{{ report.year }}</td>
                            <td class="px-4 py-3"><span class="rounded-full bg-slate-100 px-2.5 py-1 text-[10px] font-bold text-slate-700">{{ report.period_label }}</span></td>
                            <td class="px-4 py-3 text-center"><span class="inline-flex min-w-12 justify-center rounded-lg bg-teal-50 px-2 py-1 font-bold text-teal-700">{{ formatNumber(report.complaint_type_total) }}</span></td>
                            <td class="px-4 py-3 text-center"><span class="inline-flex min-w-12 justify-center rounded-lg bg-indigo-50 px-2 py-1 font-bold text-indigo-700">{{ formatNumber(report.destination_total) }}</span></td>
                            <td class="px-4 py-3 text-center"><span class="inline-flex min-w-12 justify-center rounded-lg bg-amber-50 px-2 py-1 font-bold text-amber-700">{{ formatNumber(report.media_total) }}</span></td>
                            <td class="px-4 py-3 text-center"><span class="inline-flex min-w-12 justify-center rounded-lg bg-rose-50 px-2 py-1 font-bold text-rose-700">{{ formatNumber(report.follow_up_total) }}</span></td>
                            <td class="px-4 py-3">
                                <div class="flex gap-2">
                                    <button type="button" class="rounded-lg bg-slate-100 p-2 text-slate-600 transition hover:bg-slate-200" title="Edit" @click="openEdit(report)">
                                        <PencilSquareIcon class="h-4 w-4" />
                                    </button>
                                    <button type="button" class="rounded-lg bg-rose-50 p-2 text-rose-600 transition hover:bg-rose-100 disabled:opacity-40" title="Hapus" :disabled="deletingId === report.id" @click="remove(report)">
                                        <TrashIcon class="h-4 w-4" />
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="reports.length === 0">
                            <td colspan="8" class="px-4 py-16 text-center text-slate-400">
                                <ChatBubbleLeftRightIcon class="mx-auto h-10 w-10 text-slate-300" />
                                <strong class="mt-2 block text-sm text-slate-600">Belum ada data UPP</strong>
                                <span class="mt-1 block text-xs">Tambahkan laporan pertama untuk tahun {{ filter.year }}.</span>
                                <button type="button" class="mt-4 inline-flex items-center gap-1.5 rounded-xl bg-purple-600 px-4 py-2 text-xs font-bold text-white" @click="openCreate">
                                    <PlusIcon class="h-4 w-4" />Tambah Data
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <div v-if="modalOpen" class="fixed inset-0 z-[100] grid place-items-center bg-slate-950/45 p-4 backdrop-blur-xs" @click.self="closeDialog">
            <form class="flex max-h-[92vh] w-full max-w-4xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl" @submit.prevent="submit">
                <header class="flex items-start justify-between border-b border-slate-100 p-5">
                    <div>
                        <div class="flex items-center gap-2">
                            <span class="text-[10px] font-black uppercase tracking-wider text-purple-600">{{ isEditing ? 'Edit Data' : 'Input Baru' }}</span>
                            <span v-if="isEditing" class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-700">Mode Edit</span>
                        </div>
                        <h2 class="mt-1 text-xl font-bold text-slate-900">{{ isEditing ? `UPP · Triwulan ${form.quarter} ${form.year}` : 'Form Input Data UPP' }}</h2>
                    </div>
                    <button type="button" class="grid h-9 w-9 place-items-center rounded-lg bg-slate-100 text-slate-600" aria-label="Tutup" @click="closeDialog">
                        <XMarkIcon class="h-5 w-5" />
                    </button>
                </header>

                <div class="flex-1 space-y-4 overflow-y-auto p-5">
                    <div class="rounded-2xl bg-slate-50 p-4">
                        <div class="mb-3 flex items-center gap-3">
                            <span class="grid h-8 w-8 place-items-center rounded-lg bg-slate-700 text-xs font-black text-white">1</span>
                            <div>
                                <strong class="block text-sm text-slate-800">Periode Laporan</strong>
                                <small class="text-xs text-slate-400">Perubahan tahun atau triwulan otomatis memuat data yang tersimpan.</small>
                            </div>
                        </div>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <label class="grid gap-1 text-xs font-semibold text-slate-600">
                                Tahun
                                <input v-model.number="form.year" type="number" min="2000" max="2100" required class="h-11 rounded-xl border border-slate-200 bg-white px-3 text-slate-800">
                                <small v-if="errorFor('year')" class="text-rose-600">{{ errorFor('year') }}</small>
                            </label>
                            <label class="grid gap-1 text-xs font-semibold text-slate-600">
                                Triwulan
                                <select v-model.number="form.quarter" required class="h-11 rounded-xl border border-slate-200 bg-white px-3 text-slate-800">
                                    <option :value="1">Triwulan I</option>
                                    <option :value="2">Triwulan II</option>
                                    <option :value="3">Triwulan III</option>
                                    <option :value="4">Triwulan IV</option>
                                </select>
                                <small v-if="errorFor('quarter')" class="text-rose-600">{{ errorFor('quarter') }}</small>
                            </label>
                        </div>
                    </div>

                    <div v-for="group in groups" :key="group.key" class="rounded-2xl p-4" :class="group.soft">
                        <div class="mb-3 flex items-center justify-between gap-3">
                            <div class="flex items-center gap-3">
                                <span class="grid h-8 w-8 place-items-center rounded-lg text-xs font-black text-white" :class="group.badge">{{ group.number }}</span>
                                <div>
                                    <strong class="block text-sm text-slate-800">{{ group.title }}</strong>
                                    <small class="text-xs text-slate-500">Masukkan bilangan bulat ≥ 0 untuk setiap kategori.</small>
                                </div>
                            </div>
                            <span class="rounded-xl bg-white px-3 py-1.5 text-xs font-black text-slate-800 shadow-xs">Total: {{ formatNumber(totals[group.key]) }}</span>
                        </div>
                        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            <label v-for="([field, label]) in group.fields" :key="field" class="grid gap-1 text-xs font-semibold text-slate-600">
                                <span>{{ label }}</span>
                                <input
                                    v-model.number="form[field]"
                                    type="number"
                                    min="0"
                                    max="10000000"
                                    inputmode="numeric"
                                    required
                                    class="h-11 rounded-xl border border-slate-200 bg-white px-3 text-slate-800"
                                    @blur="sanitizeInteger(field)"
                                >
                                <small v-if="errorFor(field)" class="text-rose-600">{{ errorFor(field) }}</small>
                            </label>
                        </div>
                    </div>

                    <div class="rounded-xl p-4 text-xs" :class="isBalanced ? 'bg-emerald-50 text-emerald-800' : 'bg-rose-50 text-rose-800'" role="status">
                        <strong class="block text-sm">{{ isBalanced ? 'Data konsisten' : 'Perlu diperiksa' }}</strong>
                        <span class="mt-0.5 block">{{ balanceMessage }}</span>
                        <small v-if="errorFor('balance')" class="mt-1 block font-bold text-rose-700">{{ errorFor('balance') }}</small>
                    </div>
                </div>

                <footer class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 bg-slate-50/80 px-5 py-4">
                    <div>
                        <small class="block text-[10px] font-bold uppercase text-slate-400">Total Keseluruhan</small>
                        <strong class="text-xl text-slate-900">{{ formatNumber(overallTotal) }}</strong>
                    </div>
                    <div class="flex gap-2">
                        <button type="button" class="rounded-xl bg-slate-200 px-4 py-2.5 text-xs font-bold text-slate-700 hover:bg-slate-300 disabled:opacity-50" :disabled="isLoading" @click="resetCurrent">Reset</button>
                        <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-purple-600 px-5 py-2.5 text-xs font-bold text-white shadow-sm hover:bg-purple-700 disabled:opacity-50" :disabled="isLoading || !isBalanced">
                            <span v-if="isLoading" class="ajax-spinner" aria-hidden="true"></span>
                            <span>{{ isLoading ? 'Menyimpan...' : submitLabel }}</span>
                        </button>
                    </div>
                </footer>
            </form>
        </div>

        <Transition name="toast">
            <div v-if="notification.visible" class="ajax-notification visible" :class="notification.type">
                <span class="ajax-notification-icon">{{ notification.type === 'success' ? '✓' : '!' }}</span>
                <span class="ajax-notification-copy">
                    <strong>{{ notification.type === 'success' ? 'Berhasil' : 'Gagal' }}</strong>
                    <small>{{ notification.message }}</small>
                </span>
                <button type="button" aria-label="Tutup notifikasi" @click="notification.visible = false">×</button>
            </div>
        </Transition>
    </div>
</template>
