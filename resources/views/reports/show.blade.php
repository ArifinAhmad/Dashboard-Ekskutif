@extends('layouts.app')
@section('title', $reportConfig['label'])
@section('content')
@php
    $chartOnly = ($reportConfig['presentation'] ?? 'table') === 'chart';
    $serviceChartReport = $module === 'pelayanan' && in_array($report, ['rawat-jalan', 'rawat-inap', 'igd'], true);
    $administrativeVueReport = in_array($module, ['kasir', 'keuangan'], true) && in_array($report, ['pembayaran-cara-bayar', 'pendapatan-cara-bayar', 'rekening-tahun', 'saldo-bulanan', 'laporan-keuangan'], true);
    $supportVueReport = ($module === 'pelayanan' && in_array($report, ['laboratorium', 'radiologi'], true)) || in_array($module, ['farmasi', 'nonmedis', 'dapur', 'mutu'], true);
@endphp
@if($serviceChartReport)
<div data-service-report-vue-root><div class="vue-mount-fallback"><strong>Memuat visualisasi pelayanan...</strong><span>Jika tampilan tidak muncul, muat ulang halaman.</span></div></div>
<script type="application/json" data-service-report-initial-state>@json($serviceReportInitialState, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)</script>
@elseif($administrativeVueReport)
<div data-administrative-report-vue-root><div class="vue-mount-fallback"><strong>Memuat laporan...</strong><span>Jika tampilan tidak muncul, muat ulang halaman.</span></div></div>
<script type="application/json" data-administrative-report-initial-state>@json($administrativeReportInitialState, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)</script>
@elseif($supportVueReport)
<div data-support-report-vue-root><div class="vue-mount-fallback"><strong>Memuat analitik penunjang...</strong><span>Jika tampilan tidak muncul, muat ulang halaman.</span></div></div>
<script type="application/json" data-support-report-initial-state>@json($supportReportInitialState, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)</script>
@else
@if(!($reportConfig['hide_heading'] ?? false))<div class="page-heading report-heading"><div><span class="eyebrow">{{ strtoupper($moduleConfig['label']) }}</span><h1>{{ $reportConfig['label'] }}</h1><p>Data periode {{ $from->format('d/m/Y') }} sampai {{ $to->format('d/m/Y') }}{{ $chartOnly ? ', disajikan sebagai grafik.' : ', maksimum 10 baris per halaman.' }}</p></div><span class="status {{ $connected ? 'ok' : 'error' }}">{{ $connected ? 'SIMRS terhubung' : 'SIMRS tidak terhubung' }}</span></div>@endif
<form class="filter-bar compact-filter" method="GET" data-report-period-form><div class="period-presets" aria-label="Preset periode"><button type="button" data-period-months="3">3 Bulan</button><button type="button" data-period-months="6">6 Bulan</button><button type="button" data-period-months="9">9 Bulan</button></div><label>Dari<input type="date" name="from" value="{{ $from->toDateString() }}"></label><label>Sampai<input type="date" name="to" value="{{ $to->toDateString() }}"></label><button class="button primary" type="submit">Tampilkan</button><button class="button secondary" type="submit" name="refresh" value="1">Perbarui Data</button>@if(($reportConfig['export'] ?? true) && $implemented && auth()->user()->hasPermission('report.export'))<div class="export-actions"><a class="button secondary excel-button" href="{{ route('reports.export', [$module, $report, 'from' => $from->toDateString(), 'to' => $to->toDateString()]) }}">Excel</a><a class="button secondary pdf-button" href="{{ route('reports.export.pdf', [$module, $report, 'from' => $from->toDateString(), 'to' => $to->toDateString()]) }}">PDF</a></div>@endif</form>
@if($serviceChartReport)<div class="service-report-toolbar" data-service-chart-filter><div><span class="eyebrow">PERIODE GRAFIK</span><strong>Kelompokkan visualisasi pelayanan</strong></div><div class="service-period-tabs" role="group" aria-label="Filter periode grafik"><button class="active" type="button" data-chart-period="all">Semua</button><button type="button" data-chart-period="daily">Harian</button><button type="button" data-chart-period="monthly">Bulanan</button></div></div>@endif
@if(!$connected)<div class="alert warning">Koneksi SIMRS belum tersedia. Laporan tidak menjalankan query.</div>
@elseif(!$implemented)<div class="roadmap-card"><span class="eyebrow">ROADMAP TERDAFTAR</span><h2>Modul siap untuk tahap implementasi query</h2></div>
@else
    @if(isset($result['_cache']))<div class="cache-status"><span class="cache-dot {{ $result['_cache']['hit'] ? 'hit' : 'fresh' }}"></span><span>{{ $result['_cache']['hit'] ? 'Data dari cache lokal' : 'Data terbaru dari SIMRS' }}</span><small>Disimpan {{ \Carbon\CarbonImmutable::parse($result['_cache']['stored_at'])->translatedFormat('d M Y H:i:s') }}, berlaku sampai {{ \Carbon\CarbonImmutable::parse($result['_cache']['expires_at'])->format('H:i:s') }}</small></div>@endif
    @if(!$serviceChartReport)<div class="metric-grid compact report-metrics">
        @foreach($result['summary'] as $label => $value)
            @php
                $normalizedLabel = str($label)->lower();
                $icon = $normalizedLabel->contains('rujuk') ? 'referral' : ($normalizedLabel->contains('baru') ? 'new-patient' : ($normalizedLabel->contains('lama') ? 'history' : ($normalizedLabel->contains('laki') ? 'male' : ($normalizedLabel->contains('perempuan') ? 'female' : ($normalizedLabel->contains('layani') ? 'served' : 'total')))));
            @endphp
            <article class="metric-card report-metric tone-{{ $icon }}"><span class="summary-icon"><svg viewBox="0 0 24 24" aria-hidden="true">
                @if($icon === 'referral')<path d="M4 20v-8a4 4 0 0 1 4-4h11M15 4l4 4-4 4M8 4a3 3 0 1 0 0 6"/>
                @elseif($icon === 'new-patient')<path d="M15 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2M8 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8M19 8v6M16 11h6"/>
                @elseif($icon === 'history')<path d="M3 12a9 9 0 1 0 3-6.7L3 8M3 3v5h5M12 7v5l3 2"/>
                @elseif($icon === 'male')<path d="M10 14a5 5 0 1 0 0-10 5 5 0 0 0 0 10ZM14 4h6v6M14 10l6-6M10 14v7M6 18h8"/>
                @elseif($icon === 'female')<path d="M12 14a5 5 0 1 0 0-10 5 5 0 0 0 0 10ZM12 14v8M8 19h8"/>
                @elseif($icon === 'served')<path d="m4 12 5 5L20 6"/><circle cx="12" cy="12" r="10"/>
                @else<path d="M4 19V9M10 19V5M16 19v-8M22 19V3M2 19h22"/>@endif
            </svg></span><div><span>{{ $label }}</span><strong>{{ number_format($value, 0, ',', '.') }}</strong><small>{{ $from->format('d/m/Y') }} - {{ $to->format('d/m/Y') }}</small></div></article>
        @endforeach
    </div>@endif
    @if($chartOnly)
        <div class="report-chart-grid">
        @foreach($result['sections'] as $section)
            @php
                $chartRows = collect($section['rows']);
                $previousSection = collect($previousResult['sections'] ?? [])->firstWhere('title', $section['title']);
                $previousRows = collect($previousSection['rows'] ?? []);
                $chartConfig = $section['chart'] ?? [];
                $numericKeys = collect($section['formats'] ?? [])->filter(fn ($format) => in_array($format, ['number', 'currency'], true))->keys();
                if ($numericKeys->isEmpty()) {
                    $numericKeys = collect(array_keys($section['columns']))->filter(fn ($key) => $chartRows->contains(fn ($row) => is_numeric(data_get($row, $key))));
                }
                $categoryKeys = collect(array_keys($section['columns']))->reject(fn ($key) => $numericKeys->contains($key));
                $seriesKeys = $numericKeys->count() > 1 ? $numericKeys->reject(fn ($key) => $key === 'total') : $numericKeys;
                if ($seriesKeys->isEmpty() && $numericKeys->contains('total')) {
                    $seriesKeys = collect(['total']);
                }
                $categories = $chartRows->map(function ($row) use ($categoryKeys) {
                    return $categoryKeys->map(fn ($key) => (string) data_get($row, $key, '-'))->filter()->implode(' · ');
                })->values();
                $isTrend = str_contains($section['title'], 'Per Tanggal') || str_contains($section['title'], 'Per Bulan');
                $isComposition = $seriesKeys->count() === 1 && (str_contains($section['title'], 'Cara Bayar') || str_contains($section['title'], 'Status'));
                $chartType = $serviceChartReport ? (abs(crc32($section['title'])) % 2 === 0 ? 'line' : 'bar') : ($chartConfig['type'] ?? ($isTrend ? 'line' : ($isComposition ? 'donut' : 'bar')));
                $periodGroup = str_contains($section['title'], 'Per Bulan') ? 'monthly' : (str_contains($section['title'], 'Per Tanggal') ? 'daily' : 'general');
                $chartPayload = [
                    'title' => $section['title'],
                    'type' => $chartType,
                    'format' => collect($section['formats'] ?? [])->contains('currency') ? 'currency' : 'number',
                    'categories' => isset($chartConfig['category']) ? $chartRows->pluck($chartConfig['category'])->values() : $categories,
                    'totals' => isset($chartConfig['scalar_key']) ? $chartRows->pluck($chartConfig['scalar_key'])->map(fn ($value) => (float) $value)->values() : collect(),
                    'series' => collect($chartConfig['series'] ?? $seriesKeys->mapWithKeys(fn ($key) => [$key => $section['columns'][$key] ?? str($key)->headline()->toString()]))->map(function ($label, $key) use ($chartRows) {
                        return ['name' => $label, 'data' => $chartRows->pluck($key)->map(fn ($value) => (float) $value)->values()];
                    })->values(),
                ];
                $primaryKey = $numericKeys->contains('total') ? 'total' : $seriesKeys->first();
                $currentValue = (float) $chartRows->sum(fn ($row) => (float) data_get($row, $primaryKey, 0));
                $previousValue = (float) $previousRows->sum(fn ($row) => (float) data_get($row, $primaryKey, 0));
                $delta = $previousValue > 0 ? round(($currentValue - $previousValue) / $previousValue * 100, 1) : null;
                $sparklineValues = $chartRows->map(fn ($row) => (float) data_get($row, $primaryKey, 0))->values();
                $moduleTone = match ($report) { 'rawat-jalan' => 'teal', 'rawat-inap' => 'indigo', default => 'rose' };
                $sparklinePalette = ['#18a87a', '#6657d9', '#f05276', '#3b82f6', '#f59e0b', '#06b6d4', '#a855f7', '#84cc16', '#ec4899', '#0ea5e9', '#f97316', '#14b8a6'];
                $sparklineColor = $sparklinePalette[$loop->index % count($sparklinePalette)];
                $metricLabel = $report === 'rawat-inap' ? 'episode · periode terpilih' : 'kunjungan · periode terpilih';
                if ($serviceChartReport) {
                    $chartPayload['type'] = 'sparkline';
                    $chartPayload['sparkline'] = $sparklineValues;
                    $chartPayload['color'] = $sparklineColor;
                }
            @endphp
            <article class="panel report-chart-panel {{ $serviceChartReport ? 'service-report-chart-card service-kpi-summary-card tone-'.$moduleTone : '' }}" data-report-chart data-period-group="{{ $periodGroup }}" data-chart-title="{{ $section['title'] }}" data-chart-type="{{ $serviceChartReport ? 'SPARKLINE' : strtoupper($chartType) }}" data-chart-count="{{ $chartRows->count() }}">
                <script type="application/json" data-chart-json>@json($chartPayload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)</script>
                @if(!$serviceChartReport && !($chartConfig['hide_header'] ?? false))<div class="panel-head report-panel-head"><div><span class="eyebrow">VISUALISASI DATA</span><h2>{{ $section['title'] }}</h2><p>{{ $isTrend ? 'Perkembangan data berdasarkan waktu.' : 'Perbandingan data berdasarkan kategori.' }}</p></div><div class="chart-panel-actions"><span class="chart-type-badge">{{ strtoupper($chartType) }}</span><span class="data-count">{{ number_format($chartRows->count(), 0, ',', '.') }} kategori</span><div class="chart-view-toggle" role="group" aria-label="Mode tampilan {{ $section['title'] }}"><button class="active" type="button" data-chart-view="chart">Grafik</button><button type="button" data-chart-view="numbers">Angka</button></div></div></div>@endif
                @if($chartRows->isNotEmpty() && $seriesKeys->isNotEmpty())
                    @if($serviceChartReport)<button class="service-kpi-card-head" type="button" data-chart-detail-open aria-label="Buka detail {{ $section['title'] }}"><span class="service-kpi-module-icon" aria-hidden="true">@include('partials.dashboard-icon', ['icon' => $report === 'rawat-inap' ? 'bed' : ($report === 'igd' ? 'activity' : 'patients')])</span><span class="service-kpi-heading"><strong>{{ $section['title'] }}</strong><small>{{ number_format($chartRows->count(), 0, ',', '.') }} kategori layanan</small></span><svg class="service-kpi-chevron" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg></button><div class="service-kpi-value-row"><strong>{{ number_format($currentValue, 0, ',', '.') }}</strong>@if($delta !== null)<span class="service-kpi-delta {{ $delta >= 0 ? 'up' : 'down' }}">{{ $delta >= 0 ? '↗' : '↘' }} {{ number_format(abs($delta), 1, ',', '.') }}%</span>@else<span class="service-kpi-delta neutral">-</span>@endif</div><span class="service-kpi-metric-label">{{ $metricLabel }}</span>@endif
                    <div class="report-chart-canvas" data-report-chart-canvas role="img" aria-label="{{ $section['title'] }}"></div>
                    <div class="report-number-view" data-report-number-view hidden>
                        @foreach($chartRows as $row)
                            <article class="report-number-card"><strong>{{ $categories[$loop->index] ?: 'Kategori '.($loop->iteration) }}</strong><div>@foreach($seriesKeys as $key)<span><small>{{ $section['columns'][$key] ?? str($key)->headline() }}</small><b>{{ ($section['formats'][$key] ?? null) === 'currency' ? 'Rp '.number_format((float) data_get($row, $key), 0, ',', '.') : number_format((float) data_get($row, $key), 0, ',', '.') }}</b></span>@endforeach</div></article>
                        @endforeach
                    </div>
                    @if(!$serviceChartReport)<div class="report-chart-hint">Pilih Grafik atau Angka untuk mengubah cara membaca data.</div>@endif
                @else<div class="report-chart-empty">Tidak ada data pada periode ini.</div>@endif
            </article>
        @endforeach
        </div>
        @if($serviceChartReport)<nav class="service-chart-pagination" data-chart-pagination aria-label="Halaman grafik pelayanan"><button type="button" data-chart-page-prev aria-label="Halaman sebelumnya">‹</button><div data-chart-page-numbers></div><button type="button" data-chart-page-next aria-label="Halaman berikutnya">›</button><span data-chart-page-status aria-live="polite"></span></nav>@endif
        @if($serviceChartReport)
            <dialog class="app-modal service-chart-detail-modal" data-chart-detail-modal>
                <div class="modal-card">
                    <div class="modal-head"><div><span class="eyebrow">DETAIL VISUALISASI</span><h2 data-chart-detail-title>Detail Grafik</h2></div><button type="button" data-chart-detail-close aria-label="Tutup detail">×</button></div>
                    <div class="modal-body service-chart-detail-body"><div class="service-chart-detail-meta"><span data-chart-detail-type>GRAFIK</span><strong data-chart-detail-count>0 kategori</strong><small>{{ $from->format('d/m/Y') }} - {{ $to->format('d/m/Y') }}</small></div><div class="service-chart-detail-numbers" data-chart-detail-content></div></div>
                    <div class="modal-actions"><button class="button primary" type="button" data-chart-detail-close>Tutup</button></div>
                </div>
            </dialog>
        @endif
    @else
    <div class="report-sections">
        @foreach($result['sections'] as $section)
            @php($rows = collect($section['rows']))
            <article class="panel report-panel" data-load-more-table>
                <div class="panel-head report-panel-head"><div><span class="eyebrow">RINCIAN DATA</span><h2>{{ $section['title'] }}</h2></div><div class="table-tools"><form method="GET" class="sort-form">@foreach(request()->except(['section_sort', 'section_direction', 'section_page']) as $key => $value)@if(is_scalar($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif @endforeach @foreach((array) request('section_sort', []) as $key => $value)@if((int) $key !== $loop->parent?->index)<input type="hidden" name="section_sort[{{ $key }}]" value="{{ $value }}">@endif @endforeach @foreach((array) request('section_direction', []) as $key => $value)@if((int) $key !== $loop->parent?->index)<input type="hidden" name="section_direction[{{ $key }}]" value="{{ $value }}">@endif @endforeach<select name="section_sort[{{ $loop->index }}]" aria-label="Kolom urutan"><option value="">Urutan awal</option>@foreach($section['columns'] as $key => $label)<option value="{{ $key }}" @selected(($section['sort_column'] ?? null) === $key)>{{ $label }}</option>@endforeach</select><select name="section_direction[{{ $loop->index }}]" aria-label="Arah urutan"><option value="asc" @selected(($section['sort_direction'] ?? 'asc') === 'asc')>A-Z / Terkecil</option><option value="desc" @selected(($section['sort_direction'] ?? '') === 'desc')>Z-A / Terbesar</option></select><button type="submit">Urutkan</button></form><span class="data-count">{{ number_format($section['total_rows'] ?? $rows->count(), 0, ',', '.') }} data</span></div></div>
                <div class="table-wrap"><table><thead><tr><th class="row-number">No</th>@foreach($section['columns'] as $key => $label)<th class="{{ in_array(($section['formats'][$key] ?? null), ['number', 'currency']) ? 'numeric' : '' }}">{{ $label }}</th>@endforeach</tr></thead><tbody>
                @if($rows->isNotEmpty())@include('reports.partials.rows', ['section' => $section])@else<tr><td colspan="{{ count($section['columns']) + 1 }}" class="empty">Tidak ada data pada periode ini.</td></tr>@endif
                </tbody></table></div>
                @if(($section['total_rows'] ?? 0) > 0)<div class="table-pagination load-more-pagination"><span><strong data-shown-count>{{ min($rows->count(), $section['total_rows']) }}</strong> dari {{ $section['total_rows'] }} data ditampilkan</span>@if(($section['last_page'] ?? 1) > 1)<a class="load-more-button" href="{{ request()->fullUrlWithQuery(['section_page' => array_replace((array) request('section_page', []), [$loop->index => 2])]) }}" data-load-more-url="{{ route('reports.data', [$module, $report], false) }}" data-section="{{ $loop->index }}" data-page="2" data-last-page="{{ $section['last_page'] }}" data-from="{{ $from->toDateString() }}" data-to="{{ $to->toDateString() }}" data-sort="{{ $section['sort_column'] }}" data-direction="{{ $section['sort_direction'] }}"><span>Tampilkan 10 berikutnya</span><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></a>@endif</div>@endif
            </article>
        @endforeach
    </div>
    @endif
@endif
@endif
@endsection
