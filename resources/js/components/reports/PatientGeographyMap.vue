<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { ArrowPathIcon, MapPinIcon } from '@heroicons/vue/24/outline';
import { loadNtbGeoJson, NTB_REGION_BY_KEY, resolveNtbRegionKey } from '../../maps/ntbRegions';

const props = defineProps({
    rows: { type: Array, default: () => [] },
    accentColor: { type: String, default: '#0d9488' },
    selectedRegion: { type: String, default: '' },
    height: { type: Number, default: 410 },
});

const emit = defineEmits(['select-region']);

const mapElement = ref(null);
const loading = ref(true);
const loadError = ref('');

let leafletLib = null;
let mapInstance = null;
let geoLayer = null;
let badgeLayer = null;
let resizeObserver = null;
let fullBounds = null;
const featureLayers = new Map();

const palette = ['#e2e8f0', '#ccfbf1', '#5eead4', '#14b8a6', '#0f766e', '#f59e0b', '#ea580c'];

const aggregated = computed(() => {
    const mapped = new Map();
    const unmapped = [];
    let totalAll = 0;
    let totalMapped = 0;

    (props.rows || []).forEach((row) => {
        const label = String(row?.label ?? '').trim();
        const value = Number(row?.values?.[0]?.value ?? row?.total ?? 0);
        if (!Number.isFinite(value) || value <= 0) return;

        totalAll += value;
        const regionKey = resolveNtbRegionKey(label);
        if (regionKey && NTB_REGION_BY_KEY.has(regionKey)) {
            mapped.set(regionKey, (mapped.get(regionKey) ?? 0) + value);
            totalMapped += value;
        } else {
            unmapped.push({ label: label || 'Lainnya', total: value });
        }
    });

    const maxMapped = Math.max(1, ...Array.from(mapped.values(), (value) => Number(value) || 0));

    return {
        mapped,
        unmapped,
        totalAll,
        totalMapped,
        mappedRegionsCount: mapped.size,
        maxMapped,
    };
});

const selectedKey = computed(() => resolveNtbRegionKey(props.selectedRegion));

const colorFor = (total) => {
    if (!total) return palette[0];
    const ratio = total / aggregated.value.maxMapped;
    const index = Math.min(palette.length - 1, Math.max(1, Math.ceil(ratio * (palette.length - 1))));
    return palette[index];
};

const formatNumber = (value) => Number(value || 0).toLocaleString('id-ID');

const escapeHtml = (value) => String(value ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');

const featureStyle = (regionKey, isHovered = false) => {
    const total = aggregated.value.mapped.get(regionKey) ?? 0;
    const isSelected = selectedKey.value === regionKey;

    return {
        color: isSelected ? '#ea580c' : isHovered ? '#0f172a' : '#ffffff',
        weight: isSelected ? 3 : isHovered ? 2.4 : 1.4,
        fillColor: colorFor(total),
        fillOpacity: total > 0 ? (isSelected || isHovered ? 0.98 : 0.88) : 0.72,
    };
};

const tooltipHtml = (regionKey, fallbackName) => {
    const meta = NTB_REGION_BY_KEY.get(regionKey);
    const name = meta?.name || fallbackName || 'Wilayah';
    const total = aggregated.value.mapped.get(regionKey) ?? 0;
    const pct = aggregated.value.totalAll > 0 ? ((total / aggregated.value.totalAll) * 100).toFixed(1).replace('.', ',') : '0,0';

    return `<div style="min-width:130px;font-family:inherit;line-height:1.35">
        <strong style="display:block;font-size:12px;color:#0f172a">${escapeHtml(name)}</strong>
        <span style="display:block;margin-top:2px;font-size:11px;font-weight:700;color:#0f766e">${formatNumber(total)} pasien</span>
        <small style="display:block;font-size:10px;color:#64748b">${pct}% dari total</small>
    </div>`;
};

const renderBadges = () => {
    if (!leafletLib || !mapInstance || !badgeLayer) return;
    badgeLayer.clearLayers();

    NTB_REGION_BY_KEY.forEach((region, key) => {
        const total = aggregated.value.mapped.get(key) ?? 0;
        if (total <= 0) return;

        const isSelected = selectedKey.value === key;
        const icon = leafletLib.divIcon({
            className: 'ntb-map-badge-wrapper',
            html: `<div style="display:inline-flex;align-items:center;padding:2px 6px;border-radius:9999px;background:${isSelected ? '#ea580c' : 'rgba(255,255,255,0.94)'};color:${isSelected ? '#ffffff' : '#0f172a'};border:1px solid ${isSelected ? '#c2410c' : 'rgba(15,23,42,0.16)'};box-shadow:0 2px 6px rgba(15,23,42,0.16);font-size:10px;font-weight:800;line-height:1.2;white-space:nowrap;transform:translate(-50%,-50%);pointer-events:none">${formatNumber(total)}</div>`,
            iconSize: [0, 0],
            iconAnchor: [0, 0],
        });

        leafletLib.marker(region.anchor, { icon, interactive: false, keyboard: false }).addTo(badgeLayer);
    });
};

const refreshLayerStyles = () => {
    featureLayers.forEach((layer, regionKey) => {
        const fallbackName = layer.feature?.properties?.shapeName;
        layer.setStyle(featureStyle(regionKey));
        layer.setTooltipContent(tooltipHtml(regionKey, fallbackName));
    });
    renderBadges();
};

const resetView = () => {
    if (!mapInstance || !fullBounds) return;
    mapInstance.fitBounds(fullBounds, { padding: [18, 18], animate: true });
    if (props.selectedRegion) {
        emit('select-region', '');
    }
};

const focusRegion = (regionKey) => {
    if (!mapInstance || !regionKey) return;
    const layer = featureLayers.get(regionKey);
    if (!layer) return;
    mapInstance.fitBounds(layer.getBounds(), { padding: [36, 36], maxZoom: 10, animate: true });
};

const initMap = async () => {
    if (!mapElement.value) return;
    loading.value = true;
    loadError.value = '';

    try {
        const [{ default: L }, geojson] = await Promise.all([
            import('leaflet'),
            loadNtbGeoJson(),
            import('leaflet/dist/leaflet.css'),
        ]);
        leafletLib = L;

        if (!mapElement.value) return;
        if (mapInstance) {
            mapInstance.remove();
            mapInstance = null;
        }
        featureLayers.clear();

        mapInstance = L.map(mapElement.value, {
            attributionControl: false,
            zoomControl: true,
            scrollWheelZoom: false,
            minZoom: 7,
            maxZoom: 11,
        });

        geoLayer = L.geoJSON(geojson, {
            style: (feature) => featureStyle(resolveNtbRegionKey(feature.properties?.shapeName)),
            onEachFeature: (feature, layer) => {
                const regionKey = resolveNtbRegionKey(feature.properties?.shapeName);
                if (!regionKey) return;
                featureLayers.set(regionKey, layer);

                layer.bindTooltip(tooltipHtml(regionKey, feature.properties?.shapeName), {
                    sticky: true,
                    direction: 'top',
                    offset: [0, -8],
                });

                layer.on({
                    mouseover: () => {
                        layer.setStyle(featureStyle(regionKey, true));
                        layer.bringToFront();
                    },
                    mouseout: () => {
                        layer.setStyle(featureStyle(regionKey, false));
                    },
                    click: () => {
                        const meta = NTB_REGION_BY_KEY.get(regionKey);
                        const name = meta?.name || feature.properties?.shapeName || '';
                        emit('select-region', props.selectedRegion === name ? '' : name);
                        focusRegion(regionKey);
                    },
                });
            },
        }).addTo(mapInstance);

        badgeLayer = L.layerGroup().addTo(mapInstance);
        fullBounds = geoLayer.getBounds();
        mapInstance.fitBounds(fullBounds, { padding: [18, 18] });

        L.control.attribution({ position: 'bottomleft', prefix: false })
            .addAttribution('Batas wilayah: geoBoundaries / BPS, WFP, OCHA')
            .addTo(mapInstance);

        renderBadges();

        if (selectedKey.value) {
            focusRegion(selectedKey.value);
        }

        if (typeof ResizeObserver !== 'undefined') {
            resizeObserver = new ResizeObserver(() => {
                if (!mapInstance) return;
                mapInstance.invalidateSize({ pan: false });
                if (fullBounds && !selectedKey.value) {
                    mapInstance.fitBounds(fullBounds, { padding: [18, 18], animate: false });
                }
            });
            resizeObserver.observe(mapElement.value);
        }
    } catch {
        loadError.value = 'Peta wilayah tidak dapat dimuat. Muat ulang halaman untuk mencoba lagi.';
    } finally {
        loading.value = false;
    }
};

watch(() => props.rows, () => {
    refreshLayerStyles();
}, { deep: true });

watch(selectedKey, (nextKey) => {
    refreshLayerStyles();
    if (nextKey) {
        focusRegion(nextKey);
    } else if (mapInstance && fullBounds) {
        mapInstance.fitBounds(fullBounds, { padding: [18, 18], animate: true });
    }
});

onMounted(() => {
    initMap();
});

onBeforeUnmount(() => {
    resizeObserver?.disconnect();
    resizeObserver = null;
    featureLayers.clear();
    if (mapInstance) {
        mapInstance.remove();
        mapInstance = null;
    }
});
</script>

<template>
    <div class="space-y-3">
        <div class="overflow-hidden rounded-2xl border border-sky-200/80 bg-white shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-sky-100 bg-sky-50/70 px-3.5 py-2.5">
                <div class="inline-flex items-center gap-2 text-xs font-bold text-slate-700">
                    <MapPinIcon class="h-4 w-4 text-teal-600" />
                    <span>Peta Sebaran Pasien Nusa Tenggara Barat</span>
                </div>
                <div class="flex items-center gap-2">
                    <span class="hidden rounded-lg border border-sky-200/80 bg-white px-2 py-1 text-[10px] font-black tracking-wider text-slate-500 sm:inline-block" title="Arah Utara">U ↑</span>
                    <button
                        type="button"
                        class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-bold text-slate-700 shadow-xs transition hover:border-teal-400 hover:text-teal-700"
                        @click="resetView"
                    >
                        <ArrowPathIcon class="h-3.5 w-3.5" />
                        <span>Reset Peta</span>
                    </button>
                </div>
            </div>

            <div
                class="isolate relative z-0 overflow-hidden"
                style="background: linear-gradient(180deg, #dbeafe 0%, #e0f2fe 48%, #cffafe 100%)"
            >
                <div
                    ref="mapElement"
                    class="w-full"
                    :style="{ height: `${height}px` }"
                    role="img"
                    aria-label="Peta sebaran geografis pasien Nusa Tenggara Barat"
                ></div>

                <div
                    v-if="loading"
                    class="absolute inset-0 z-[500] grid place-items-center bg-sky-50/85 text-xs font-semibold text-slate-600 backdrop-blur-[1px]"
                >
                    Memuat peta wilayah NTB...
                </div>
                <div
                    v-else-if="loadError"
                    class="absolute inset-0 z-[500] grid place-items-center bg-rose-50/95 p-6 text-center text-xs font-semibold text-rose-700"
                >
                    {{ loadError }}
                </div>

                <div
                    v-if="!loading && !loadError"
                    class="pointer-events-none absolute bottom-3 right-3 z-[450] rounded-xl border border-white/80 bg-white/90 px-3 py-2 text-[10px] text-slate-600 shadow-sm backdrop-blur"
                >
                    <strong class="block text-[10px] font-bold text-slate-800">Kepadatan Pasien</strong>
                    <div class="mt-1.5 flex items-center gap-1">
                        <span class="text-[9px] text-slate-400">0</span>
                        <span
                            v-for="(swatch, idx) in palette"
                            :key="idx"
                            class="h-2.5 w-4 rounded-sm border border-slate-300/60"
                            :style="{ background: swatch }"
                        ></span>
                        <span class="text-[9px] font-bold text-slate-700">{{ formatNumber(aggregated.maxMapped) }}</span>
                    </div>
                </div>
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200/80 bg-slate-50/80 px-3.5 py-2.5 text-[11px] text-slate-600">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                <span>
                    Terpetakan di NTB:
                    <strong class="text-slate-900">{{ formatNumber(aggregated.totalMapped) }}</strong>
                    pasien ({{ aggregated.mappedRegionsCount }}/10 kab/kota)
                </span>
                <span v-if="selectedRegion" class="inline-flex items-center gap-1.5 rounded-full bg-orange-100 px-2.5 py-0.5 text-[10px] font-bold text-orange-800">
                    Fokus: {{ selectedRegion }}
                    <button type="button" class="underline hover:text-orange-950" @click="resetView">Semua</button>
                </span>
            </div>
            <span class="text-[10px] text-slate-400">Klik wilayah pada peta atau daftar untuk fokus</span>
        </div>

        <div v-if="aggregated.unmapped.length" class="rounded-xl border border-slate-200/80 bg-white px-3.5 py-2.5">
            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Wilayah Luar NTB / Lainnya</p>
            <div class="mt-2 flex flex-wrap gap-1.5">
                <span
                    v-for="item in aggregated.unmapped"
                    :key="item.label"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1 text-[11px] text-slate-700"
                >
                    <span class="max-w-[160px] truncate">{{ item.label }}</span>
                    <strong class="text-slate-900">{{ formatNumber(item.total) }}</strong>
                </span>
            </div>
        </div>
    </div>
</template>

<style scoped>
:deep(.leaflet-container) {
    background: transparent !important;
    font-family: inherit;
}

:deep(.ntb-map-badge-wrapper) {
    background: transparent !important;
    border: 0 !important;
}

:deep(.leaflet-tooltip) {
    border: 1px solid rgba(15, 23, 42, 0.1);
    border-radius: 0.75rem;
    padding: 0.45rem 0.65rem;
    box-shadow: 0 10px 25px -5px rgba(15, 23, 42, 0.18);
}
</style>
