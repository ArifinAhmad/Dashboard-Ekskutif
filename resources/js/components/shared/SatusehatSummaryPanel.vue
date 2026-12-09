<script setup>
import { computed, defineAsyncComponent, ref, watch } from 'vue';
import { ArrowPathIcon, ArrowTopRightOnSquareIcon, BarsArrowDownIcon, BarsArrowUpIcon, CalendarDaysIcon } from '@heroicons/vue/24/outline';
import LoadingAlertBanner from './LoadingAlertBanner.vue';

const VueApexCharts = defineAsyncComponent(() => import('vue3-apexcharts'));

const props = defineProps({
    satusehat: { type: Object, default: null },
    series: { type: Array, default: () => [] },
    rawSeries: { type: Array, default: () => [] },
    from: { type: String, default: '' },
    to: { type: String, default: '' },
    displayMode: { type: String, default: 'today' },
    dataEndpoint: { type: String, default: '' },
    trendCategories: { type: Array, default: () => [] },
    sentSeries: { type: Array, default: () => [] },
    totalSeries: { type: Array, default: () => [] },
    percentageSeries: { type: Array, default: () => [] },
    basicSeries: { type: Array, default: () => [] },
    supportingSeries: { type: Array, default: () => [] },
    allSeries: { type: Array, default: () => [] },
    conditionSentSeries: { type: Array, default: () => [] },
    conditionPercentageSeries: { type: Array, default: () => [] },
    overallScoreSeries: { type: Array, default: () => [] },
    loading: { type: Boolean, default: false },
});

const localDate = (date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
const todayString = () => localDate(new Date());

const activeTab = ref('trend');
const trendMode = ref('overall');
const unitSort = ref('desc');
const categorySort = ref('desc');
const selectedGroup = ref('Semua');
const selectedResourceClass = ref('Semua');
const onlyActiveCategories = ref(false);

const overrideData = ref(null);
const localLoading = ref(false);
const periodError = ref('');
const ssPreset = ref(props.displayMode || 'today');
const ssFrom = ref(props.from || todayString());
const ssTo = ref(props.to || todayString());
const ssSelectedMonth = ref((props.from || todayString()).slice(0, 7));
const ssYear = ref(Number((props.to || todayString()).slice(0, 4)) || new Date().getFullYear());
const ssBucketGrouping = ref('days');
let periodController = null;

watch(
    () => [props.satusehat, props.from, props.to, props.displayMode],
    () => {
        overrideData.value = null;
        periodError.value = '';
        ssFrom.value = props.from || todayString();
        ssTo.value = props.to || todayString();
        ssSelectedMonth.value = ssFrom.value.slice(0, 7);
        ssYear.value = Number(ssTo.value.slice(0, 4)) || new Date().getFullYear();
        ssPreset.value = props.displayMode || 'today';
        ssBucketGrouping.value = props.displayMode === 'month' ? 'weeks' : 'days';
    },
);

const isCustomPeriod = computed(() => overrideData.value !== null);
const isPanelLoading = computed(() => props.loading || localLoading.value);
const activeSatusehat = computed(() => overrideData.value?.satusehat || props.satusehat);
const activeFrom = computed(() => overrideData.value?.from || props.from || ssFrom.value);
const activeTo = computed(() => overrideData.value?.to || props.to || ssTo.value);

const activeRawSeries = computed(() => {
    if (overrideData.value?.series) {
        return overrideData.value.series;
    }
    return props.rawSeries?.length ? props.rawSeries : (props.series || []);
});

const canTogglePanelWeekGrouping = computed(() =>
    isCustomPeriod.value
    && activeRawSeries.value.length > 7
    && activeRawSeries.value.every((row) => /^\d{4}-\d{2}-\d{2}$/.test(String(row.bucket || ''))),
);

const activeDisplaySeries = computed(() => {
    if (!isCustomPeriod.value) {
        return props.series || [];
    }
    const raw = activeRawSeries.value;
    if (!canTogglePanelWeekGrouping.value || ssBucketGrouping.value !== 'weeks') {
        return raw;
    }
    const grouped = new Map();
    const monthSet = new Set(raw.map((row) => String(row.bucket).slice(0, 7)));
    const multipleMonths = monthSet.size > 1;
    raw.forEach((row) => {
        const bucket = String(row.bucket || '');
        const ym = bucket.slice(0, 7);
        const day = Number.parseInt(bucket.slice(8, 10), 10) || 1;
        const week = Math.min(5, Math.max(1, Math.ceil(day / 7)));
        const key = `${ym}-W${week}`;
        if (!grouped.has(key)) {
            const range = week === 1 ? '1-7' : week === 2 ? '8-14' : week === 3 ? '15-21' : week === 4 ? '22-28' : '29-akhir';
            const monthLabel = String(row.label || '').split(' ').slice(-1)[0] || ym;
            grouped.set(key, {
                bucket: key,
                label: multipleMonths ? `Minggu ${week} (${monthLabel})` : `Minggu ${week} (${range})`,
                satusehat_sent: 0,
                satusehat_total: 0,
                satusehat_percentage: 0,
                satusehat_condition_sent: 0,
                satusehat_condition_visits: 0,
                satusehat_condition_percentage: 0,
                satusehat_basic_sent: 0,
                satusehat_supporting_sent: 0,
                satusehat_all_sent: 0,
                satusehat_overall_score: 0,
            });
        }
        const entry = grouped.get(key);
        entry.satusehat_sent += Number(row.satusehat_sent || 0);
        entry.satusehat_total += Number(row.satusehat_total || 0);
        entry.satusehat_condition_sent += Number(row.satusehat_condition_sent || 0);
        entry.satusehat_condition_visits += Number(row.satusehat_condition_visits || 0);
        entry.satusehat_basic_sent += Number(row.satusehat_basic_sent || 0);
        entry.satusehat_supporting_sent += Number(row.satusehat_supporting_sent || 0);
        entry.satusehat_all_sent += Number(row.satusehat_all_sent || 0);
        entry.satusehat_percentage = entry.satusehat_total > 0
            ? Math.round((entry.satusehat_sent / entry.satusehat_total) * 1000) / 10
            : 0;
        entry.satusehat_condition_percentage = entry.satusehat_total > 0
            ? Math.round((Math.min(entry.satusehat_total, entry.satusehat_condition_visits) / entry.satusehat_total) * 1000) / 10
            : 0;
        entry.satusehat_overall_score = entry.satusehat_total > 0
            ? Math.round(((entry.satusehat_percentage + entry.satusehat_condition_percentage) / 2) * 10) / 10
            : 0;
    });
    return Array.from(grouped.values());
});

const seriesField = (field, fallbackProp) => {
    if (isCustomPeriod.value || (props.series && props.series.length)) {
        return activeDisplaySeries.value.map((row) => Number(row[field] || 0));
    }
    return fallbackProp || [];
};

const activeTrendCategories = computed(() =>
    (isCustomPeriod.value || (props.series && props.series.length))
        ? activeDisplaySeries.value.map((row) => row.label)
        : (props.trendCategories || []),
);
const activeSentSeries = computed(() => seriesField('satusehat_sent', props.sentSeries));
const activeTotalSeries = computed(() => seriesField('satusehat_total', props.totalSeries));
const activePercentageSeries = computed(() => seriesField('satusehat_percentage', props.percentageSeries));
const activeSupportingSeries = computed(() => seriesField('satusehat_supporting_sent', props.supportingSeries));
const activeAllSeries = computed(() => seriesField('satusehat_all_sent', props.allSeries));
const activeConditionSentSeries = computed(() => seriesField('satusehat_condition_sent', props.conditionSentSeries));
const activeConditionPercentageSeries = computed(() => seriesField('satusehat_condition_percentage', props.conditionPercentageSeries));
const activeOverallScoreSeries = computed(() => seriesField('satusehat_overall_score', props.overallScoreSeries));

const presetRangeDates = (preset) => {
    const end = new Date();
    const endStr = localDate(end);
    if (preset === 'today') return [endStr, endStr];
    if (preset === 'week') {
        const start = new Date(end.getFullYear(), end.getMonth(), end.getDate() - 6);
        return [localDate(start), endStr];
    }
    if (preset === 'month') {
        const start = new Date(end.getFullYear(), end.getMonth(), 1);
        return [localDate(start), endStr];
    }
    const monthMap = { months_3: 3, months_6: 6, months_9: 9 };
    const months = monthMap[preset] || 3;
    const start = new Date(end.getFullYear(), end.getMonth() - months + 1, 1);
    return [localDate(start), endStr];
};

const fetchSatusehatPeriod = async (params) => {
    if (!props.dataEndpoint) return;
    if (periodController) {
        periodController.abort();
    }
    periodController = new AbortController();
    localLoading.value = true;
    periodError.value = '';
    try {
        const query = new URLSearchParams(params);
        const response = await fetch(`${props.dataEndpoint}?${query}`, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            signal: periodController.signal,
        });
        if (!response.ok) {
            throw new Error(`Gagal memuat periode Satu Sehat (${response.status})`);
        }
        const data = await response.json();
        overrideData.value = {
            satusehat: data.satusehat || null,
            series: data.series || [],
            from: data.from || params.from || ssFrom.value,
            to: data.to || params.to || ssTo.value,
            period: data.period || params.period || 'range',
        };
        if (overrideData.value.from) ssFrom.value = overrideData.value.from;
        if (overrideData.value.to) ssTo.value = overrideData.value.to;
    } catch (error) {
        if (error?.name === 'AbortError') return;
        periodError.value = error?.message || 'Gagal memuat data Satu Sehat untuk periode yang dipilih.';
    } finally {
        localLoading.value = false;
    }
};

const selectSatusehatPreset = (preset) => {
    ssPreset.value = preset;
    if (preset === 'range') return;
    if (preset === 'monthly_weeks') {
        const [y, m] = (ssSelectedMonth.value || todayString().slice(0, 7)).split('-');
        ssBucketGrouping.value = 'weeks';
        fetchSatusehatPeriod({
            period: 'monthly_weeks',
            year: Number(y) || new Date().getFullYear(),
            month: Number(m) || (new Date().getMonth() + 1),
        });
        return;
    }
    if (preset === 'monthly') {
        ssBucketGrouping.value = 'days';
        fetchSatusehatPeriod({
            period: 'monthly',
            year: Number(ssYear.value) || new Date().getFullYear(),
            month: 12,
        });
        return;
    }
    const [from, to] = presetRangeDates(preset);
    ssFrom.value = from;
    ssTo.value = to;
    ssBucketGrouping.value = preset === 'month' ? 'weeks' : 'days';
    fetchSatusehatPeriod({
        period: 'range',
        from,
        to,
    });
};

const applySatusehatPeriod = () => {
    if (ssPreset.value === 'monthly_weeks') {
        selectSatusehatPreset('monthly_weeks');
        return;
    }
    if (ssPreset.value === 'monthly') {
        selectSatusehatPeriod('monthly');
        return;
    }
    ssPreset.value = 'range';
    fetchSatusehatPeriod({
        period: 'range',
        from: ssFrom.value,
        to: ssTo.value,
    });
};

const resetToDashboardPeriod = () => {
    overrideData.value = null;
    periodError.value = '';
    ssFrom.value = props.from || todayString();
    ssTo.value = props.to || todayString();
    ssPreset.value = props.displayMode || 'today';
    ssSelectedMonth.value = ssFrom.value.slice(0, 7);
    ssYear.value = Number(ssTo.value.slice(0, 4)) || new Date().getFullYear();
};

const orgCode = computed(() => activeSatusehat.value?.orgCode || '1000266238');
const facilityName = computed(() => activeSatusehat.value?.facilityName || 'RS Mutiara Sukma');
const dashboardUrl = computed(() => activeSatusehat.value?.dashboardUrl || 'https://satusehat.kemkes.go.id/data/dashboard/7afbe4cf-32df-4738-a833-2ab378271300');

const units = computed(() => {
    const list = [...(activeSatusehat.value?.byUnit || [])];
    const dir = unitSort.value === 'asc' ? 1 : -1;
    return list.sort((a, b) => (Number(a.sent || 0) - Number(b.sent || 0)) * dir || String(a.unit || '').localeCompare(String(b.unit || ''), 'id'));
});
const unitMax = computed(() => Math.max(1, ...units.value.map((row) => Number(row.sent || 0))));
const instalasis = computed(() => activeSatusehat.value?.byInstalasi || []);

const allCategories = computed(() => activeSatusehat.value?.categories || []);
const categoryGroups = computed(() => activeSatusehat.value?.byGroup || []);
const activeCategoriesCount = computed(() => Number(activeSatusehat.value?.activeCategoriesCount ?? allCategories.value.filter((item) => Number(item.sent || 0) > 0).length));
const totalCategoriesCount = computed(() => Number(activeSatusehat.value?.totalCategoriesCount ?? allCategories.value.length));
const totalAllResourcesSent = computed(() => Number(activeSatusehat.value?.totalAllResourcesSent ?? activeSatusehat.value?.totalSent ?? 0));

const compliance = computed(() => {
    const raw = activeSatusehat.value?.compliance || null;
    if (raw) {
        return raw;
    }
    const encounterSent = Number(activeSatusehat.value?.totalSent || 0);
    const encounterPct = Number(activeSatusehat.value?.percentage || 0);
    const totalAll = totalAllResourcesSent.value;
    return {
        categoryNumber: totalAll > 0 ? (encounterPct > 50 ? 2 : 4) : 5,
        categoryLabel: totalAll > 0 ? (encounterPct > 50 ? 'Kategori 2' : 'Kategori 4') : 'Kategori 5',
        categoryTitle: 'Ringkasan Capaian Satu Sehat',
        categoryDescription: '',
        tone: encounterPct > 50 ? 'sky' : 'amber',
        meetsBasicThreshold: encounterPct > 50,
        hasSupportingResources: totalAll > encounterSent,
        basic: {
            totalSent: encounterSent,
            encounterSent,
            encounterPercentage: encounterPct,
            conditionSent: 0,
            conditionVisits: 0,
            conditionPercentage: 0,
            averagePercentage: encounterPct,
        },
        supporting: {
            totalSent: Math.max(0, totalAll - encounterSent),
            activeCategoriesCount: 0,
            totalCategoriesCount: 15,
        },
        tiers: [],
    };
});

const effectiveAllSeries = computed(() => {
    const all = activeAllSeries.value || [];
    if (all.some((v) => Number(v) > 0)) {
        return all;
    }
    return activeSentSeries.value || [];
});

const effectiveScoreSeries = computed(() => {
    const score = activeOverallScoreSeries.value || [];
    if (score.some((v) => Number(v) > 0)) {
        return score;
    }
    return activePercentageSeries.value || [];
});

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
    if (selectedResourceClass.value !== 'Semua') {
        list = list.filter((item) => (item.resourceClass || 'Penunjang') === selectedResourceClass.value);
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
    chart: { toolbar: { show: false }, zoom: { enabled: false }, fontFamily: 'inherit', foreColor: '#64748b', animations: { enabled: false } },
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
                const resClass = row?.resourceClass || 'Penunjang';
                return `${Number(value || 0).toLocaleString('id-ID')} record (Resource ${resClass}) · ${visits} kunjungan (${pct}%)`;
            },
        },
    },
}));

const hasTrendData = computed(() =>
    effectiveAllSeries.value.some((value) => Number(value) > 0)
    || (activeSentSeries.value || []).some((value) => Number(value) > 0)
    || (activeTotalSeries.value || []).some((value) => Number(value) > 0),
);
const hasCategoryChartData = computed(() => categoryChartRows.value.some((row) => Number(row.sent || 0) > 0));

const chartType = computed(() => {
    if (trendMode.value === 'breakdown') return 'bar';
    return 'line';
});

const chartSeries = computed(() => {
    if (trendMode.value === 'breakdown') {
        return [
            { name: 'Encounter (Dasar)', data: activeSentSeries.value || [] },
            { name: 'Condition (Dasar)', data: activeConditionSentSeries.value || [] },
            { name: 'Resource Penunjang', data: activeSupportingSeries.value || [] },
        ];
    }
    if (trendMode.value === 'percentage') {
        return [
            { name: 'Persentase Encounter (%)', data: activePercentageSeries.value || [] },
            { name: 'Persentase Condition (%)', data: activeConditionPercentageSeries.value || [] },
            { name: 'Skor Dasar (%)', data: effectiveScoreSeries.value },
        ];
    }
    return [
        { name: 'Total Data Keseluruhan', type: 'column', data: effectiveAllSeries.value },
        { name: 'Capaian Resource Dasar (%)', type: 'line', data: effectiveScoreSeries.value },
    ];
});

const chartOptions = computed(() => {
    if (trendMode.value === 'breakdown') {
        return {
            chart: { stacked: true, toolbar: { show: false }, zoom: { enabled: false }, fontFamily: 'inherit', foreColor: '#64748b', animations: { enabled: false } },
            colors: ['#0284c7', '#10b981', '#6366f1'],
            plotOptions: {
                bar: {
                    borderRadius: 5,
                    columnWidth: '48%',
                    dataLabels: { total: { enabled: true, formatter: (val) => Number(val || 0).toLocaleString('id-ID'), style: { fontSize: '10px', fontWeight: 700, color: '#0f172a' } } },
                },
            },
            dataLabels: { enabled: false },
            grid: { borderColor: '#e2e8f0', strokeDashArray: 4, padding: { top: 16 } },
            xaxis: { categories: activeTrendCategories.value, labels: { style: { colors: '#94a3b8', fontSize: '10px' } } },
            yaxis: { min: 0, forceNiceScale: true, title: { text: 'Jumlah Record FHIR', style: { fontSize: '10px', color: '#64748b', fontWeight: 700 } }, labels: { formatter: (value) => Math.round(value).toLocaleString('id-ID') } },
            legend: { position: 'top', horizontalAlign: 'right', fontSize: '11px' },
            tooltip: {
                shared: true,
                intersect: false,
                y: {
                    formatter: (value, { dataPointIndex }) => {
                        const visits = Number(activeTotalSeries.value?.[dataPointIndex] || 0).toLocaleString('id-ID');
                        return `${Number(value || 0).toLocaleString('id-ID')} data (dari ${visits} kunjungan)`;
                    },
                },
            },
        };
    }

    if (trendMode.value === 'percentage') {
        return {
            chart: { toolbar: { show: false }, zoom: { enabled: false }, fontFamily: 'inherit', foreColor: '#64748b', animations: { enabled: false } },
            colors: ['#0284c7', '#f59e0b', '#10b981'],
            stroke: { width: [3, 3, 2], curve: 'smooth', dashArray: [0, 0, 5] },
            markers: { size: 4, hover: { size: 6 } },
            annotations: {
                yaxis: [{
                    y: 50,
                    borderColor: '#059669',
                    strokeDashArray: 4,
                    label: {
                        text: 'Batas Target Kategori 1 (>50%)',
                        style: { background: '#ecfdf5', color: '#047857', fontSize: '10px', fontWeight: 700 },
                    },
                }],
            },
            dataLabels: {
                enabled: true,
                formatter: (value) => `${Number(value || 0).toLocaleString('id-ID', { maximumFractionDigits: 1 })}%`,
                style: { fontSize: '9px', fontWeight: 700 },
                background: { enabled: true, borderRadius: 4, padding: 2, opacity: 0.85, borderWidth: 0 },
            },
            grid: { borderColor: '#e2e8f0', strokeDashArray: 4, padding: { top: 16 } },
            xaxis: { categories: activeTrendCategories.value, labels: { style: { colors: '#94a3b8', fontSize: '10px' } } },
            yaxis: { min: 0, max: 100, title: { text: 'Persentase Capaian (%)', style: { fontSize: '10px', color: '#059669', fontWeight: 700 } }, labels: { formatter: (value) => `${Math.round(value)}%` } },
            legend: { position: 'top', horizontalAlign: 'right', fontSize: '11px' },
            tooltip: {
                shared: true,
                intersect: false,
                y: { formatter: (value) => `${Number(value || 0).toLocaleString('id-ID', { maximumFractionDigits: 1 })}%` },
            },
        };
    }

    return {
        chart: { toolbar: { show: false }, zoom: { enabled: false }, fontFamily: 'inherit', foreColor: '#64748b', animations: { enabled: false } },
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
        xaxis: { categories: activeTrendCategories.value, labels: { style: { colors: '#94a3b8', fontSize: '10px' } } },
        yaxis: [
            {
                min: 0,
                forceNiceScale: true,
                title: { text: 'Total Data Keseluruhan (FHIR)', style: { fontSize: '10px', color: '#64748b', fontWeight: 700 } },
                labels: { formatter: (value) => Math.round(value).toLocaleString('id-ID') },
            },
            {
                opposite: true,
                min: 0,
                max: 100,
                title: { text: 'Capaian Dasar (%)', style: { fontSize: '10px', color: '#059669', fontWeight: 700 } },
                labels: { formatter: (value) => `${Math.round(value)}%` },
            },
        ],
        legend: { position: 'top', horizontalAlign: 'right', fontSize: '11px' },
        tooltip: {
            shared: true,
            intersect: false,
            y: {
                formatter: (value, { seriesIndex, dataPointIndex }) => {
                    const enc = Number(activeSentSeries.value?.[dataPointIndex] || 0).toLocaleString('id-ID');
                    const cond = Number(activeConditionSentSeries.value?.[dataPointIndex] || 0).toLocaleString('id-ID');
                    const sup = Number(activeSupportingSeries.value?.[dataPointIndex] || 0).toLocaleString('id-ID');
                    const encPct = Number(activePercentageSeries.value?.[dataPointIndex] || 0).toLocaleString('id-ID', { maximumFractionDigits: 1 });
                    const condPct = Number(activeConditionPercentageSeries.value?.[dataPointIndex] || 0).toLocaleString('id-ID', { maximumFractionDigits: 1 });
                    if (seriesIndex === 1) {
                        return `${Number(value || 0).toLocaleString('id-ID', { maximumFractionDigits: 1 })}% (Encounter ${encPct}% · Condition ${condPct}%)`;
                    }
                    return `${Number(value || 0).toLocaleString('id-ID')} data (Encounter ${enc} + Condition ${cond} + Penunjang ${sup})`;
                },
            },
        },
    };
});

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

const complianceBadgeTone = (tone) => {
    if (tone === 'emerald') return 'bg-emerald-100 text-emerald-800 border border-emerald-200';
    if (tone === 'sky') return 'bg-sky-100 text-sky-800 border border-sky-200';
    if (tone === 'amber') return 'bg-amber-100 text-amber-800 border border-amber-200';
    if (tone === 'rose') return 'bg-rose-100 text-rose-800 border border-rose-200';
    return 'bg-slate-100 text-slate-700 border border-slate-200';
};
</script>

<template>
    <section v-if="activeSatusehat" class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <header class="flex flex-col gap-3 border-b border-slate-100 p-5 lg:flex-row lg:items-center lg:justify-between">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <p class="text-[10px] font-black uppercase tracking-wider text-sky-600">Integrasi Kemenkes · Satu Sehat</p>
                    <span class="rounded-full border border-sky-200 bg-sky-50 px-2.5 py-0.5 text-[10px] font-bold text-sky-700">Kode Satu Sehat: {{ orgCode }}</span>
                    <span class="rounded-full px-2.5 py-0.5 text-[10px] font-bold" :class="complianceBadgeTone(compliance.tone)">{{ compliance.categoryLabel }} · {{ compliance.categoryTitle }}</span>
                </div>
                <h2 class="mt-1.5 text-xl font-bold text-slate-900">Tren Pencapaian &amp; Kategori Pengiriman Satu Sehat</h2>
                <p class="mt-1 text-xs text-slate-400">{{ facilityName }} — Periode hasil pengiriman: <strong class="text-slate-700">{{ activeFrom }} s/d {{ activeTo }}</strong> ({{ isCustomPeriod ? 'Periode Khusus Panel Satu Sehat' : 'Mengikuti Periode Dashboard Utama' }}).</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a
                    :href="dashboardUrl"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex items-center gap-1.5 rounded-xl border border-sky-200 bg-sky-50 px-3 py-2 text-xs font-bold text-sky-700 transition hover:bg-sky-100"
                >
                    Dashboard Kemenkes <ArrowTopRightOnSquareIcon class="h-3.5 w-3.5" />
                </a>
                <button
                    type="button"
                    class="rounded-xl px-4 py-2 text-xs font-bold transition"
                    :class="activeTab === 'trend' ? 'bg-sky-600 text-white shadow' : 'border border-slate-200 bg-slate-50 text-slate-500 hover:bg-slate-100'"
                    @click="activeTab = 'trend'"
                >
                    Tren Keseluruhan
                </button>
                <button
                    type="button"
                    class="rounded-xl px-4 py-2 text-xs font-bold transition"
                    :class="activeTab === 'categories' ? 'bg-sky-600 text-white shadow' : 'border border-slate-200 bg-slate-50 text-slate-500 hover:bg-slate-100'"
                    @click="activeTab = 'categories'"
                >
                    Kategori ({{ activeCategoriesCount }}/{{ totalCategoriesCount }})
                </button>
                <button
                    type="button"
                    class="rounded-xl px-4 py-2 text-xs font-bold transition"
                    :class="activeTab === 'units' ? 'bg-sky-600 text-white shadow' : 'border border-slate-200 bg-slate-50 text-slate-500 hover:bg-slate-100'"
                    @click="activeTab = 'units'"
                >
                    Unit ({{ units.length }})
                </button>
            </div>
        </header>

        <div v-if="dataEndpoint" class="flex flex-col gap-3 border-b border-slate-100 bg-sky-50/40 px-5 py-3.5 xl:flex-row xl:items-center xl:justify-between">
            <div class="flex flex-wrap items-center gap-1.5">
                <span class="mr-1 inline-flex items-center gap-1 text-[11px] font-bold uppercase tracking-wider text-sky-700"><CalendarDaysIcon class="h-3.5 w-3.5" />Periode Satu Sehat:</span>
                <button
                    v-for="opt in [
                        ['today', 'Hari Ini'],
                        ['week', 'Mingguan (7 Hari)'],
                        ['month', 'Bulan Ini'],
                        ['monthly_weeks', 'Minggu 1-4'],
                        ['months_3', '3 Bulan'],
                        ['months_6', '6 Bulan'],
                        ['months_9', '9 Bulan'],
                        ['monthly', '12 Bulan'],
                        ['range', 'Rentang Tanggal'],
                    ]"
                    :key="opt[0]"
                    type="button"
                    class="rounded-lg border px-2.5 py-1.5 text-xs font-bold transition disabled:opacity-50"
                    :class="ssPreset === opt[0] ? 'border-sky-600 bg-sky-600 text-white shadow-xs' : 'border-slate-200 bg-white text-slate-600 hover:border-sky-300 hover:text-sky-700'"
                    :disabled="isPanelLoading"
                    @click="selectSatusehatPreset(opt[0])"
                >
                    {{ opt[1] }}
                </button>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <template v-if="ssPreset === 'range'">
                    <input v-model="ssFrom" type="date" aria-label="Tanggal mulai Satu Sehat" class="rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs">
                    <span class="text-xs text-slate-400">s/d</span>
                    <input v-model="ssTo" type="date" aria-label="Tanggal akhir Satu Sehat" class="rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs">
                    <button type="button" class="rounded-lg bg-sky-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-sky-700 disabled:opacity-50" :disabled="isPanelLoading" @click="applySatusehatPeriod">Tampilkan</button>
                </template>
                <template v-else-if="ssPreset === 'monthly_weeks'">
                    <input v-model="ssSelectedMonth" type="month" aria-label="Bulan Minggu 1-4 Satu Sehat" class="rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs">
                    <button type="button" class="rounded-lg bg-sky-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-sky-700 disabled:opacity-50" :disabled="isPanelLoading" @click="applySatusehatPeriod">Tampilkan</button>
                </template>
                <template v-else-if="ssPreset === 'monthly'">
                    <select v-model.number="ssYear" aria-label="Tahun 12 Bulan Satu Sehat" class="rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs">
                        <option v-for="offset in 6" :key="offset" :value="new Date().getFullYear() - 5 + offset">{{ new Date().getFullYear() - 5 + offset }}</option>
                    </select>
                    <button type="button" class="rounded-lg bg-sky-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-sky-700 disabled:opacity-50" :disabled="isPanelLoading" @click="applySatusehatPeriod">Tampilkan</button>
                </template>
                <button
                    v-if="isCustomPeriod"
                    type="button"
                    class="rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-600 hover:bg-slate-100"
                    :disabled="isPanelLoading"
                    @click="resetToDashboardPeriod"
                >
                    Ikuti Dashboard
                </button>
                <button
                    type="button"
                    class="inline-flex items-center gap-1 rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-bold text-white hover:bg-slate-800 disabled:opacity-50"
                    :disabled="isPanelLoading"
                    @click="applySatusehatPeriod"
                >
                    <ArrowPathIcon class="h-3.5 w-3.5" :class="isPanelLoading ? 'animate-spin' : ''" />{{ isPanelLoading ? 'Memuat...' : 'Perbarui' }}
                </button>
            </div>
        </div>
        <div v-if="localLoading" class="border-b border-slate-100 px-5 py-3">
            <LoadingAlertBanner
                :visible="localLoading"
                title="Memuat Data Satu Sehat"
                :message="`Sedang mengambil capaian & kategori pengiriman periode ${ssFrom} s/d ${ssTo}...`"
                tone="sky"
            />
        </div>
        <p v-if="periodError" class="border-b border-rose-100 bg-rose-50 px-5 py-2.5 text-xs font-semibold text-rose-700">{{ periodError }}</p>

        <div class="grid gap-3 border-b border-slate-100 bg-slate-50/70 p-4 sm:grid-cols-2 lg:grid-cols-5">
            <article class="rounded-xl bg-white p-4 shadow-xs">
                <small class="block text-[10px] font-bold uppercase text-slate-400">Total Keseluruhan Data</small>
                <strong class="mt-1 block text-2xl text-indigo-700">{{ totalAllResourcesSent.toLocaleString('id-ID') }}</strong>
                <span class="mt-1 block text-[10px] text-slate-400">Dasar {{ Number(compliance.basic?.totalSent || 0).toLocaleString('id-ID') }} + Penunjang {{ Number(compliance.supporting?.totalSent || 0).toLocaleString('id-ID') }}</span>
            </article>
            <article class="rounded-xl bg-white p-4 shadow-xs">
                <small class="block text-[10px] font-bold uppercase text-slate-400">Dasar · Encounter</small>
                <strong class="mt-1 block text-2xl text-sky-700">{{ Number(activeSatusehat.totalSent || 0).toLocaleString('id-ID') }} <span class="text-sm font-bold text-emerald-600">({{ Number(activeSatusehat.percentage || 0).toLocaleString('id-ID', { maximumFractionDigits: 1 }) }}%)</span></strong>
                <span class="mt-1 block text-[10px] text-slate-400">Dari {{ Number(activeSatusehat.totalVisits || 0).toLocaleString('id-ID') }} kunjungan aktif · Target &gt;50%</span>
            </article>
            <article class="rounded-xl bg-white p-4 shadow-xs">
                <small class="block text-[10px] font-bold uppercase text-slate-400">Dasar · Condition</small>
                <strong class="mt-1 block text-2xl text-teal-700">{{ Number(compliance.basic?.conditionSent || 0).toLocaleString('id-ID') }} <span class="text-sm font-bold text-emerald-600">({{ Number(compliance.basic?.conditionPercentage || 0).toLocaleString('id-ID', { maximumFractionDigits: 1 }) }}%)</span></strong>
                <span class="mt-1 block text-[10px] text-slate-400">{{ Number(compliance.basic?.conditionVisits || 0).toLocaleString('id-ID') }} kunjungan · Target &gt;50%</span>
            </article>
            <article class="rounded-xl bg-white p-4 shadow-xs">
                <small class="block text-[10px] font-bold uppercase text-slate-400">Resource Penunjang</small>
                <strong class="mt-1 block text-2xl text-violet-700">{{ Number(compliance.supporting?.totalSent || 0).toLocaleString('id-ID') }}</strong>
                <span class="mt-1 block text-[10px] text-slate-400">{{ Number(compliance.supporting?.activeCategoriesCount || 0) }} / {{ Number(compliance.supporting?.totalCategoriesCount || 15) }} kategori penunjang aktif</span>
            </article>
            <article class="rounded-xl bg-white p-4 shadow-xs">
                <small class="block text-[10px] font-bold uppercase text-slate-400">Capaian Kemenkes</small>
                <strong class="mt-1 block text-2xl text-slate-900">{{ compliance.categoryLabel }}</strong>
                <span class="mt-1 block text-[10px] text-slate-400">Skor Dasar {{ Number(compliance.basic?.averagePercentage || 0).toLocaleString('id-ID', { maximumFractionDigits: 1 }) }}% · {{ Number(activeSatusehat.activeUnitsCount || 0) }}/{{ Number(activeSatusehat.totalUnitsCount || 0) }} unit aktif</span>
            </article>
        </div>

        <div v-if="isPanelLoading" class="m-5 h-72 animate-pulse rounded-xl bg-slate-100"></div>

        <div v-else-if="activeTab === 'trend'" class="p-5">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 class="text-sm font-bold text-slate-900">Grafik Tren Pencapaian Keseluruhan Data Terkirim</h3>
                    <p class="text-[11px] text-slate-400">Memantau volume keseluruhan resource (Dasar + Penunjang) dan rasio kepatuhan Kemenkes pada periode {{ activeFrom }} s/d {{ activeTo }}.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <div v-if="canTogglePanelWeekGrouping" class="inline-flex rounded-xl bg-slate-100 p-1" role="group" aria-label="Pengelompokan periode Satu Sehat">
                        <button type="button" class="rounded-lg px-2.5 py-1 text-xs font-bold transition" :class="ssBucketGrouping === 'weeks' ? 'bg-white text-sky-700 shadow-xs' : 'text-slate-500'" @click="ssBucketGrouping = 'weeks'">Minggu 1-4</button>
                        <button type="button" class="rounded-lg px-2.5 py-1 text-xs font-bold transition" :class="ssBucketGrouping === 'days' ? 'bg-white text-sky-700 shadow-xs' : 'text-slate-500'" @click="ssBucketGrouping = 'days'">Per Hari</button>
                    </div>
                    <div class="inline-flex flex-wrap items-center rounded-xl bg-slate-100 p-1" role="group" aria-label="Mode grafik tren Satu Sehat">
                        <button type="button" class="rounded-lg px-3 py-1.5 text-xs font-bold transition" :class="trendMode === 'overall' ? 'bg-white text-sky-700 shadow-xs' : 'text-slate-500'" @click="trendMode = 'overall'">Keseluruhan + %</button>
                        <button type="button" class="rounded-lg px-3 py-1.5 text-xs font-bold transition" :class="trendMode === 'breakdown' ? 'bg-white text-sky-700 shadow-xs' : 'text-slate-500'" @click="trendMode = 'breakdown'">Dasar vs Penunjang</button>
                        <button type="button" class="rounded-lg px-3 py-1.5 text-xs font-bold transition" :class="trendMode === 'percentage' ? 'bg-white text-sky-700 shadow-xs' : 'text-slate-500'" @click="trendMode = 'percentage'">Persentase Dasar (%)</button>
                    </div>
                </div>
            </div>

            <VueApexCharts v-if="hasTrendData" :key="`ss-trend-${trendMode}`" :type="chartType" height="330" :options="chartOptions" :series="chartSeries" />
            <div v-else class="grid h-64 place-items-center rounded-xl border border-dashed border-slate-200 bg-slate-50 text-center text-sm text-slate-400">Belum ada data pengiriman Satu Sehat untuk periode yang dipilih.</div>

            <div class="mt-5 grid gap-4 border-t border-slate-100 pt-5 lg:grid-cols-2">
                <section class="rounded-xl border border-slate-100 bg-slate-50/70 p-4">
                    <div class="flex items-center justify-between gap-2">
                        <h4 class="text-xs font-bold uppercase tracking-wider text-slate-700">Pembagian Resource (Standar Kemenkes)</h4>
                        <span class="rounded-full px-2.5 py-0.5 text-[10px] font-bold" :class="compliance.meetsBasicThreshold ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700'">
                            {{ compliance.meetsBasicThreshold ? 'Memenuhi Target >50%' : 'Target Dasar >50%' }}
                        </span>
                    </div>
                    <div class="mt-3 grid gap-3 sm:grid-cols-2">
                        <article class="rounded-xl bg-white p-3.5 shadow-xs">
                            <div class="flex items-center justify-between">
                                <span class="rounded-md bg-sky-50 px-2 py-0.5 text-[10px] font-bold text-sky-700">Resource Dasar</span>
                                <b class="text-xs font-bold text-emerald-700">{{ Number(compliance.basic?.averagePercentage || 0).toLocaleString('id-ID', { maximumFractionDigits: 1 }) }}%</b>
                            </div>
                            <strong class="mt-2 block text-lg text-slate-900">{{ Number(compliance.basic?.totalSent || 0).toLocaleString('id-ID') }} data</strong>
                            <p class="mt-1 text-[11px] text-slate-500">Encounter: <b>{{ Number(compliance.basic?.encounterPercentage || 0).toLocaleString('id-ID', { maximumFractionDigits: 1 }) }}%</b> · Condition: <b>{{ Number(compliance.basic?.conditionPercentage || 0).toLocaleString('id-ID', { maximumFractionDigits: 1 }) }}%</b></p>
                        </article>
                        <article class="rounded-xl bg-white p-3.5 shadow-xs">
                            <div class="flex items-center justify-between">
                                <span class="rounded-md bg-violet-50 px-2 py-0.5 text-[10px] font-bold text-violet-700">Resource Penunjang</span>
                                <b class="text-xs font-bold text-violet-700">{{ Number(compliance.supporting?.activeCategoriesCount || 0) }}/{{ Number(compliance.supporting?.totalCategoriesCount || 15) }}</b>
                            </div>
                            <strong class="mt-2 block text-lg text-slate-900">{{ Number(compliance.supporting?.totalSent || 0).toLocaleString('id-ID') }} data</strong>
                            <p class="mt-1 text-[11px] text-slate-500">TTV, Tindakan, Asesmen, Obat, Lab, Radiologi, Diet, dll.</p>
                        </article>
                    </div>
                </section>

                <section v-if="compliance.tiers && compliance.tiers.length" class="rounded-xl border border-slate-100 bg-slate-50/70 p-4">
                    <div class="flex items-center justify-between gap-2">
                        <h4 class="text-xs font-bold uppercase tracking-wider text-slate-700">Status Klasifikasi Dashboard Kemenkes ({{ orgCode }})</h4>
                        <span class="rounded-full px-2.5 py-0.5 text-[10px] font-bold" :class="complianceBadgeTone(compliance.tone)">{{ compliance.categoryLabel }}</span>
                    </div>
                    <p class="mt-1.5 text-[11px] text-slate-500">{{ compliance.categoryDescription }}</p>
                    <div class="mt-3 grid gap-1.5 sm:grid-cols-5">
                        <div
                            v-for="tier in compliance.tiers"
                            :key="tier.number"
                            class="rounded-lg border p-2 text-center transition"
                            :class="tier.active ? 'border-emerald-400 bg-emerald-50 shadow-xs' : 'border-slate-200/80 bg-white text-slate-400'"
                        >
                            <b class="block text-[11px]" :class="tier.active ? 'text-emerald-800' : 'text-slate-600'">{{ tier.label }}</b>
                            <span class="mt-0.5 block text-[9px] leading-tight" :class="tier.active ? 'text-emerald-700 font-semibold' : 'text-slate-400'">{{ tier.rule }}</span>
                        </div>
                    </div>
                </section>
            </div>

            <div v-if="instalasis.length" class="mt-5 grid gap-3 border-t border-slate-100 pt-4 sm:grid-cols-3">
                <article v-for="inst in instalasis" :key="inst.instalasi" class="rounded-xl border border-slate-100 bg-slate-50/70 p-3.5">
                    <div class="flex items-center justify-between gap-2">
                        <span class="rounded-lg px-2 py-0.5 text-[10px] font-bold" :class="instalasiTone(inst.instalasi)">{{ inst.instalasi }}</span>
                        <b class="text-xs font-bold text-emerald-700">{{ Number(inst.percentage || 0).toLocaleString('id-ID', { maximumFractionDigits: 1 }) }}%</b>
                    </div>
                    <p class="mt-2 text-xs text-slate-600">
                        <strong class="text-slate-900">{{ Number(inst.sent || 0).toLocaleString('id-ID') }}</strong>
                        / {{ Number(inst.total || 0).toLocaleString('id-ID') }} Encounter terkirim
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
                            <div class="flex items-center gap-1.5">
                                <span class="rounded-md px-2 py-0.5 text-[10px] font-bold" :class="groupTone(cat.group)">{{ cat.group }}</span>
                                <span class="rounded-md bg-white px-1.5 py-0.5 text-[9px] font-bold text-slate-500 border border-slate-200/80">{{ cat.resourceClass || 'Penunjang' }}</span>
                            </div>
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
                    <span class="mx-1 h-4 w-px bg-slate-200"></span>
                    <button
                        v-for="className in ['Semua', 'Dasar', 'Penunjang']"
                        :key="`cls-${className}`"
                        type="button"
                        class="rounded-lg px-2.5 py-1 text-xs font-bold transition"
                        :class="selectedResourceClass === className ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'"
                        @click="selectedResourceClass = className"
                    >
                        {{ className === 'Semua' ? 'Semua Resource' : `Resource ${className}` }}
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
                            <span class="rounded-md border border-slate-200 bg-slate-50 px-2 py-0.5 text-[10px] font-bold text-slate-600">Resource {{ cat.resourceClass || 'Penunjang' }}</span>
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
