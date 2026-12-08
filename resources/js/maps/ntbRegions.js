export const NTB_REGIONS = [
    { key: 'KOTAMATARAM', name: 'Kota Mataram', short: 'Mataram', anchor: [-8.585, 116.115] },
    { key: 'LOMBOKBARAT', name: 'Lombok Barat', short: 'Lobar', anchor: [-8.73, 116.07] },
    { key: 'LOMBOKTENGAH', name: 'Lombok Tengah', short: 'Loteng', anchor: [-8.72, 116.29] },
    { key: 'LOMBOKTIMUR', name: 'Lombok Timur', short: 'Lotim', anchor: [-8.57, 116.56] },
    { key: 'LOMBOKUTARA', name: 'Lombok Utara', short: 'KLU', anchor: [-8.34, 116.26] },
    { key: 'SUMBAWABARAT', name: 'Sumbawa Barat', short: 'KSB', anchor: [-8.82, 116.90] },
    { key: 'SUMBAWA', name: 'Sumbawa', short: 'Sumbawa', anchor: [-8.73, 117.60] },
    { key: 'DOMPU', name: 'Dompu', short: 'Dompu', anchor: [-8.52, 118.12] },
    { key: 'KOTABIMA', name: 'Kota Bima', short: 'K. Bima', anchor: [-8.44, 118.77] },
    { key: 'BIMA', name: 'Bima', short: 'Bima', anchor: [-8.63, 118.84] },
];

export const NTB_REGION_BY_KEY = new Map(NTB_REGIONS.map((region) => [region.key, region]));

const REGION_MATCHERS = [
    { pattern: /(?:^|[^A-Z0-9])(?:KOTA\s+|KODYA\s+|KOTAMADYA\s+|KAB(?:UPATEN)?\.?\s+)?MATARAM(?:$|[^A-Z0-9])|\bMTR\b/, key: 'KOTAMATARAM' },
    { pattern: /(?:^|[^A-Z0-9])(?:KAB(?:UPATEN)?\.?\s+)?(?:LOMBOK\s*TIMUR|LOTIM)(?:$|[^A-Z0-9])/, key: 'LOMBOKTIMUR' },
    { pattern: /(?:^|[^A-Z0-9])(?:KAB(?:UPATEN)?\.?\s+)?(?:LOMBOK\s*BARAT|LOBAR)(?:$|[^A-Z0-9])/, key: 'LOMBOKBARAT' },
    { pattern: /(?:^|[^A-Z0-9])(?:KAB(?:UPATEN)?\.?\s+)?(?:LOMBOK\s*TENGAH|LOTENG)(?:$|[^A-Z0-9])/, key: 'LOMBOKTENGAH' },
    { pattern: /(?:^|[^A-Z0-9])(?:KAB(?:UPATEN)?\.?\s+)?(?:LOMBOK\s*UTARA|K\s*L\s*U|LOTARA|LOBUT)(?:$|[^A-Z0-9])/, key: 'LOMBOKUTARA' },
    { pattern: /(?:^|[^A-Z0-9])(?:KAB(?:UPATEN)?\.?\s+)?(?:SUMBAWA\s*BARAT|K\s*S\s*B)(?:$|[^A-Z0-9])/, key: 'SUMBAWABARAT' },
    { pattern: /(?:^|[^A-Z0-9])(?:KAB(?:UPATEN)?\.?\s+)?(?:SUMBAWA\s*BESAR|SUMBAWA|SBW)(?:$|[^A-Z0-9])/, key: 'SUMBAWA' },
    { pattern: /(?:^|[^A-Z0-9])(?:KAB(?:UPATEN)?\.?\s+)?(?:DOMPU|DMP)(?:$|[^A-Z0-9])/, key: 'DOMPU' },
    { pattern: /(?:^|[^A-Z0-9])(?:KOTA|KODYA|KOTAMADYA)\s*BIMA(?:$|[^A-Z0-9])/, key: 'KOTABIMA' },
    { pattern: /(?:^|[^A-Z0-9])(?:KAB(?:UPATEN)?\.?\s+)?BIMA(?:$|[^A-Z0-9])/, key: 'BIMA' },
];

export const normalizeRegionKey = (value) => String(value ?? '')
    .toUpperCase()
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .replace(/\b(KABUPATEN|KAB\.?|ADMINISTRASI)\b/g, '')
    .replace(/[^A-Z0-9]/g, '');

export const resolveNtbRegionKey = (value) => {
    const cleaned = String(value ?? '')
        .toUpperCase()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/[.,\-_/()[\]]+/g, ' ')
        .replace(/\s+/g, ' ')
        .trim();

    if (!cleaned) return null;

    for (const matcher of REGION_MATCHERS) {
        if (matcher.pattern.test(cleaned)) {
            return matcher.key;
        }
    }

    const compact = normalizeRegionKey(cleaned);
    return NTB_REGION_BY_KEY.has(compact) ? compact : null;
};

let cachedGeoJsonPromise = null;

export const loadNtbGeoJson = async () => {
    if (!cachedGeoJsonPromise) {
        cachedGeoJsonPromise = (async () => {
            const { default: ntbDistrictsUrl } = await import('./ntb-adm2.geojson?url');
            const response = await fetch(ntbDistrictsUrl);
            if (!response.ok) throw new Error('GeoJSON tidak tersedia');
            const geojson = await response.json();
            geojson.features = (geojson.features || []).filter((feature) => Boolean(resolveNtbRegionKey(feature.properties?.shapeName)));
            return geojson;
        })().catch((error) => {
            cachedGeoJsonPromise = null;
            throw error;
        });
    }

    return cachedGeoJsonPromise;
};
