<script setup>
import axios from 'axios';
import { computed, nextTick, onBeforeUnmount, reactive, ref, watch } from 'vue';
import VueApexCharts from 'vue3-apexcharts';
import { ArrowPathIcon, ChatBubbleLeftRightIcon, CheckCircleIcon, ClockIcon, MegaphoneIcon, PlusIcon } from '@heroicons/vue/24/outline';

axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';
axios.defaults.headers.common['X-CSRF-TOKEN'] = document.querySelector('meta[name="csrf-token"]')?.content || '';
axios.defaults.headers.common.Accept = 'application/json';

const props = defineProps({
    initialYear: { type: Number, required: true },
    initialReports: { type: Array, default: () => [] },
    endpoints: { type: Object, required: true },
});

const groups = [
    { key: 'complaintType', accent: 'teal', number: 2, title: 'Berdasarkan Jenis Aduan', fields: [['service_complaints', 'Pengaduan Pelayanan'], ['whistleblowing_system', 'Whistle Blowing System'], ['gratification_control', 'Pengendalian Gratifikasi'], ['conflict_of_interest', 'Benturan Kepentingan']] },
    { key: 'destination', accent: 'indigo', number: 3, title: 'Berdasarkan Tujuan Pengaduan', fields: [['destination_service', 'Bidang Pelayanan'], ['destination_support', 'Bidang Penunjang'], ['destination_administration', 'Bagian Tata Usaha']] },
    { key: 'media', accent: 'amber', number: 4, title: 'Berdasarkan Media Pengaduan', fields: [['media_suggestion_box', 'Kotak Saran'], ['media_direct', 'Langsung'], ['media_ppid_social', 'Medsos PPID'], ['media_upp_link', 'Link UPP'], ['media_whatsapp', 'Whatsapp'], ['media_jkn_mobile', 'APP JKN Mobile'], ['media_google_review', 'Google Review'], ['media_sp4n_lapor', 'SP4N LAPOR'], ['media_qr_wbs', 'QR WBS']] },
    { key: 'followUp', accent: 'rose', number: 5, title: 'Tindak Lanjut Pengaduan', fields: [['follow_up_required', 'Harus Ditindaklanjuti'], ['follow_up_processing', 'Sedang Diproses'], ['follow_up_completed', 'Selesai Ditindaklanjuti']] },
];
const detailFields = groups.flatMap((group) => group.fields.map(([name]) => name));
const emptyDetails = () => Object.fromEntries(detailFields.map((name) => [name, 0]));

const filter = reactive({ year: props.initialYear, quarter: '' });
const form = reactive({ year: props.initialYear, quarter: 1, ...emptyDetails() });
const reports = ref([...props.initialReports]);
const selectedId = ref(null);
const originalReport = ref(null);
const isLoading = ref(false);
const isFiltering = ref(false);
const deletingId = ref(null);
const errors = reactive({});
const notification = reactive({ visible: false, type: 'success', message: '' });
const dialog = ref(null);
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
    { label: 'Total Pengaduan', value: reportTotal('complaint_type_total'), note: `Akumulasi ${reports.value.length} periode`, icon: ChatBubbleLeftRightIcon, tone: 'teal' },
    { label: 'Selesai Ditindaklanjuti', value: reportTotal('follow_up_completed'), note: 'Pengaduan selesai', icon: CheckCircleIcon, tone: 'emerald' },
    { label: 'Sedang Diproses', value: reportTotal('follow_up_processing'), note: 'Masih dalam proses', icon: ClockIcon, tone: 'amber' },
    { label: 'Total Kanal Masuk', value: reportTotal('media_total'), note: 'Seluruh media pengaduan', icon: MegaphoneIcon, tone: 'rose' },
]);
const trendSeries = computed(() => [
    { name: 'Jenis Aduan', data: reports.value.map((report) => Number(report.complaint_type_total || 0)) },
    { name: 'Tujuan', data: reports.value.map((report) => Number(report.destination_total || 0)) },
    { name: 'Media', data: reports.value.map((report) => Number(report.media_total || 0)) },
    { name: 'Tindak Lanjut', data: reports.value.map((report) => Number(report.follow_up_total || 0)) },
]);
const trendOptions = computed(() => ({
    chart: { toolbar: { show: false }, zoom: { enabled: false }, fontFamily: 'inherit', foreColor: '#64748b' },
    colors: ['#0d9488', '#6366f1', '#f59e0b', '#f43f5e'],
    stroke: { curve: 'smooth', width: 3 },
    fill: { type: 'gradient', gradient: { opacityFrom: .28, opacityTo: .03, stops: [0, 90, 100] } },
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
    chart: { fontFamily: 'inherit' },
    labels: mediaFields.map(([, label]) => label),
    colors: ['#0d9488', '#6366f1', '#f59e0b', '#f43f5e', '#06b6d4', '#8b5cf6', '#84cc16', '#f97316', '#ec4899'],
    legend: { position: 'bottom', fontSize: '10px' },
    stroke: { width: 2, colors: ['#fff'] },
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
    dialog.value?.showModal();
};

const openEdit = async (report) => {
    populateForm(report);
    await nextTick();
    dialog.value?.showModal();
};

const closeDialog = () => dialog.value?.close();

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
            if (!dialog.value?.open) dialog.value?.showModal();
        }
    } catch (error) {
        if (error.code !== 'ERR_CANCELED') setErrors(error);
    } finally {
        isFiltering.value = false;
    }
};

watch(() => [filter.year, filter.quarter], () => loadReports(), { flush: 'post' });
watch(() => [form.year, form.quarter], () => {
    if (isPopulating || !dialog.value?.open || !form.year || !form.quarter) return;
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
        <section class="upp-vue-hero"><div><span>UNIT PENGELOLAAN PENGADUAN</span><h2>Ringkasan Pengaduan {{ filter.year }}</h2><p>Pantau kanal masuk, proses tindak lanjut, dan konsistensi laporan triwulan dalam satu tampilan.</p></div><button type="button" @click="openCreate"><PlusIcon class="h-5 w-5" />Tambah Data</button></section>

        <form class="upp-vue-filter" @submit.prevent="loadReports()"><div><span>FILTER LAPORAN</span><strong>Pilih tahun dan periode</strong></div><label>Tahun<input v-model.number="filter.year" type="number" min="2000" max="2100"></label><label>Triwulan<select v-model="filter.quarter"><option value="">Semua Triwulan</option><option :value="1">Triwulan I</option><option :value="2">Triwulan II</option><option :value="3">Triwulan III</option><option :value="4">Triwulan IV</option></select></label><button type="submit" :disabled="isFiltering"><ArrowPathIcon class="h-4 w-4" :class="isFiltering ? 'animate-spin' : ''" />{{ isFiltering ? 'Memuat...' : 'Tampilkan' }}</button></form>

        <section class="upp-summary-grid"><article v-for="card in summaryCards" :key="card.label" class="upp-summary-card" :class="`tone-${card.tone}`"><span><component :is="card.icon" class="h-6 w-6" /></span><div><small>{{ card.label }}</small><strong>{{ formatNumber(card.value) }}</strong><p>{{ card.note }}</p></div></article></section>

        <section class="upp-chart-grid"><article class="upp-chart-card"><div class="upp-chart-head"><div><span>TREN TRIWULAN</span><h3>Pergerakan Laporan Pengaduan</h3></div><b>{{ reports.length }} periode</b></div><div v-if="isFiltering" class="upp-chart-skeleton"></div><VueApexCharts v-else-if="reports.length" type="area" height="340" :options="trendOptions" :series="trendSeries" /><div v-else class="upp-empty-chart">Belum ada data tren untuk tahun ini.</div></article><article class="upp-chart-card"><div class="upp-chart-head"><div><span>KOMPOSISI MEDIA</span><h3>Kanal Pengaduan</h3></div></div><div v-if="isFiltering" class="upp-chart-skeleton"></div><VueApexCharts v-else-if="mediaSeries.some(value => value > 0)" type="donut" height="340" :options="mediaOptions" :series="mediaSeries" /><div v-else class="upp-empty-chart">Belum ada data media pengaduan.</div></article></section>

        <section class="panel quality-data-table-panel upp-modern-table"><div class="panel-head"><div><span class="eyebrow">DAFTAR DATA</span><h2>Data UPP {{ filter.year }}</h2><p>Klik Edit untuk memperbarui rincian laporan pada periode tertentu.</p></div><span class="data-count">{{ reports.length }} data</span></div><div class="table-wrap quality-data-table-wrap"><table class="quality-data-table upp-data-table"><thead><tr><th>No.</th><th>Tahun</th><th>Periode</th><th>Jenis Aduan</th><th>Tujuan</th><th>Media</th><th>Tindak Lanjut</th><th>Aksi</th></tr></thead><tbody><tr v-for="(report, index) in reports" :key="report.id"><td>{{ index + 1 }}</td><td>{{ report.year }}</td><td><strong class="upp-period-badge">{{ report.period_label }}</strong></td><td><span class="upp-number-badge teal">{{ formatNumber(report.complaint_type_total) }}</span></td><td><span class="upp-number-badge indigo">{{ formatNumber(report.destination_total) }}</span></td><td><span class="upp-number-badge amber">{{ formatNumber(report.media_total) }}</span></td><td><span class="upp-number-badge rose">{{ formatNumber(report.follow_up_total) }}</span></td><td><div class="quality-table-actions"><button class="button secondary" type="button" @click="openEdit(report)">Edit</button><button class="button danger" type="button" :disabled="deletingId === report.id" @click="remove(report)">{{ deletingId === report.id ? 'Menghapus...' : 'Hapus' }}</button></div></td></tr><tr v-if="reports.length === 0"><td colspan="8"><div class="upp-empty-table"><ChatBubbleLeftRightIcon class="h-10 w-10" /><strong>Belum ada data UPP</strong><span>Tambahkan laporan pertama untuk tahun {{ filter.year }}.</span><button type="button" @click="openCreate">Tambah Data</button></div></td></tr></tbody></table></div></section>

        <dialog ref="dialog" class="app-modal quality-edit-modal upp-modal" @click.self="closeDialog"><div class="modal-card"><div class="modal-head"><div><div class="flex items-center gap-2"><span class="eyebrow">{{ isEditing ? 'EDIT DATA' : 'INPUT BARU' }}</span><span v-if="isEditing" class="rounded-full bg-amber-100 px-2 py-1 text-[10px] font-black uppercase tracking-wide text-amber-700">Mode Edit Data Eksisting</span></div><h2>{{ isEditing ? `UPP · Triwulan ${form.quarter} ${form.year}` : 'Form Input Data UPP' }}</h2></div><button type="button" aria-label="Tutup" @click="closeDialog">×</button></div><div class="modal-body"><form class="upp-form pb-24" @submit.prevent="submit">
            <div class="upp-form-section upp-accent-slate"><div class="upp-form-section-head"><span>1</span><div><strong>Periode Laporan</strong><small>Perubahan tahun atau triwulan otomatis memuat data yang sudah tersimpan.</small></div></div><div class="upp-form-grid two"><label><span>Tahun</span><input v-model.number="form.year" type="number" min="2000" max="2100" required><small v-if="errorFor('year')" class="field-error">{{ errorFor('year') }}</small></label><label><span>Triwulan</span><select v-model.number="form.quarter" required><option :value="1">Triwulan I</option><option :value="2">Triwulan II</option><option :value="3">Triwulan III</option><option :value="4">Triwulan IV</option></select><small v-if="errorFor('quarter')" class="field-error">{{ errorFor('quarter') }}</small></label></div></div>
            <div v-for="group in groups" :key="group.key" class="upp-form-section" :class="`upp-accent-${group.accent}`"><div class="upp-form-section-head"><span>{{ group.number }}</span><div><strong>{{ group.title }}</strong><small>Masukkan bilangan bulat ≥ 0 untuk setiap kategori.</small></div></div><div class="upp-form-grid"><label v-for="([field, label]) in group.fields" :key="field"><span>{{ label }}</span><input v-model.number="form[field]" type="number" min="0" max="10000000" inputmode="numeric" required @blur="sanitizeInteger(field)"><small v-if="errorFor(field)" class="field-error">{{ errorFor(field) }}</small></label></div><div class="upp-group-total"><span>Total</span><strong>{{ formatNumber(totals[group.key]) }}</strong></div></div>
            <div class="upp-balance-status" :class="isBalanced ? 'balanced' : 'unbalanced'" role="status"><strong>{{ isBalanced ? 'Data konsisten' : 'Perlu diperiksa' }}</strong><span>{{ balanceMessage }}</span><small v-if="errorFor('balance')" class="field-error">{{ errorFor('balance') }}</small></div>
            <div class="upp-sticky-actions"><div><small>Total Keseluruhan</small><strong>{{ formatNumber(overallTotal) }}</strong></div><button class="button secondary" type="button" :disabled="isLoading" @click="resetCurrent">Reset</button><button class="button primary" type="submit" :disabled="isLoading || !isBalanced"><span v-if="isLoading" class="ajax-spinner" aria-hidden="true"></span>{{ isLoading ? 'Menyimpan...' : submitLabel }}</button></div>
        </form></div></div></dialog>

        <Transition name="toast"><div v-if="notification.visible" class="ajax-notification visible" :class="notification.type"><span class="ajax-notification-icon">{{ notification.type === 'success' ? '✓' : '!' }}</span><span class="ajax-notification-copy"><strong>{{ notification.type === 'success' ? 'Berhasil' : 'Gagal' }}</strong><small>{{ notification.message }}</small></span><button type="button" aria-label="Tutup notifikasi" @click="notification.visible = false">×</button></div></Transition>
    </div>
</template>
