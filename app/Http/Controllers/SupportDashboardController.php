<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReportFilterRequest;
use App\Services\AuditService;
use App\Services\IncrementalCacheService;
use App\Services\Simrs\ReportManager;
use App\Services\Simrs\SimrsCache;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class SupportDashboardController extends Controller
{
    public function __invoke(ReportFilterRequest $request, ReportManager $reports, AuditService $audit, SimrsCache $cache, IncrementalCacheService $incremental): View
    {
        $user = $request->user();
        $canPharmacy = $user->hasPermission('pharmacy.view');
        $canService = $user->hasPermission('service.view');
        abort_unless($canPharmacy || $canService, 403);
        $today = now()->toDateString();
        $from = CarbonImmutable::parse($request->validated('from', now()->subDays(29)->toDateString()));
        $to = CarbonImmutable::parse($request->validated('to', $today));
        abort_if($from->diffInDays($to) > config('simrs.date_range_max_days'), 422, 'Rentang tanggal terlalu besar.');

        $rev = ($canPharmacy ? $incremental->moduleRevision('farmasi') : 0) + ($canService ? $incremental->moduleRevision('pelayanan') : 0);
        $cacheKey = implode(':', [
            'simrs', 'support-overview', 'v2', "rev-{$rev}",
            'p'.(int) $canPharmacy, 's'.(int) $canService,
            $from->toDateString(), $to->toDateString(),
        ]);
        if ($request->boolean('refresh')) {
            $cache->forget($cacheKey);
        }

        $freshTtl = (int) config('simrs.cache_ttl', 600);
        $staleTtl = max($freshTtl, (int) config('simrs.cache_stale_ttl', 3600));
        [$payload] = $cache->rememberStaleWhileRevalidate($cacheKey, $freshTtl, $staleTtl, function () use ($canPharmacy, $canService, $from, $reports, $to): array {
            $catalog = collect(config('reports.farmasi.reports', []))->keys()
                ->map(fn (string $report) => ['module' => 'farmasi', 'report' => $report, 'allowed' => $canPharmacy])
                ->merge([
                    ['module' => 'pelayanan', 'report' => 'laboratorium', 'allowed' => $canService],
                ])->filter(fn (array $item) => $item['allowed'])->map(function (array $item) use ($reports, $from, $to) {
                    $config = config("reports.{$item['module']}.reports.{$item['report']}");
                    try {
                        $result = $reports->get($item['module'], $item['report'], $from, $to);
                        $summaryFormats = $result['summary_formats'] ?? [];
                        $summary = collect($result['summary'] ?? [])->map(fn ($value, $label) => [
                            'label' => $label,
                            'value' => (float) $value,
                            'format' => $summaryFormats[$label] ?? (str_contains(mb_strtolower((string) $label), 'nilai') || str_contains(mb_strtolower((string) $label), 'penerimaan') ? 'currency' : 'number'),
                        ])->values()->all();
                        $highlight = collect($result['sections'] ?? [])->first();
                        $formatted = $this->formatCardHighlight($item['report'], $highlight, $config['label']);

                        return [
                            'module' => $item['module'],
                            'report' => $item['report'],
                            'label' => $config['label'],
                            'cardKind' => $formatted['cardKind'],
                            'href' => route('reports.show', [$item['module'], $item['report'], 'from' => $from->toDateString(), 'to' => $to->toDateString()]),
                            'summary' => $summary,
                            'topRows' => $formatted['topRows']->all(),
                            'chartTitle' => $formatted['chartTitle'],
                            'chartFormat' => $formatted['chartFormat'],
                            'valueLabel' => $formatted['valueLabel'],
                            'available' => true,
                        ];
                    } catch (\Throwable) {
                        return [
                            'module' => $item['module'],
                            'report' => $item['report'],
                            'label' => $config['label'],
                            'cardKind' => 'default',
                            'href' => route('reports.show', [$item['module'], $item['report']]),
                            'summary' => [],
                            'topRows' => [],
                            'chartTitle' => $config['label'],
                            'chartFormat' => 'number',
                            'valueLabel' => 'Jumlah',
                            'available' => false,
                        ];
                    }
                })->values();

            $medicineCard = $catalog->firstWhere('report', 'pemberian-obat');
            $topMedicines = collect($medicineCard['topRows'] ?? [])->map(fn ($row) => [
                'label' => $row['label'],
                'subtitle' => $row['subtitle'] ?? '',
                'satuan' => $row['satuan'] ?? '',
                'value' => (float) $row['value'],
                'secondaryValue' => $row['secondaryValue'] ?? null,
                'secondaryFormat' => $row['secondaryFormat'] ?? null,
            ])->values()->all();

            return [
                'cards' => $catalog->all(),
                'topMedicines' => $topMedicines,
            ];
        });

        $audit->record($request, 'support.dashboard.view', 'support', ['from' => $from->toDateString(), 'to' => $to->toDateString()]);

        return view('support.dashboard', ['supportInitialState' => [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'cards' => $payload['cards'],
            'topMedicines' => $payload['topMedicines'],
            'showUrl' => route('support.dashboard'),
        ]]);
    }

    /**
     * @param  array<string, mixed>|null  $highlight
     * @return array{cardKind: string, chartTitle: string, chartFormat: string, valueLabel: string, topRows: Collection<int, array<string, mixed>>}
     */
    private function formatCardHighlight(string $report, ?array $highlight, string $fallbackTitle): array
    {
        $rows = collect($highlight['rows'] ?? []);
        $columns = array_keys($highlight['columns'] ?? []);
        $formats = $highlight['formats'] ?? [];
        $title = (string) ($highlight['title'] ?? $fallbackTitle);

        if ($report === 'darurat-stok' && $this->hasColumn($columns, 'nama_brng')) {
            $topRows = $rows
                ->sort(function ($a, $b): int {
                    $deficitCmp = (float) data_get($b, 'kekurangan', 0) <=> (float) data_get($a, 'kekurangan', 0);
                    if ($deficitCmp !== 0) {
                        return $deficitCmp;
                    }
                    $stockCmp = (float) data_get($a, 'saat_ini', 0) <=> (float) data_get($b, 'saat_ini', 0);
                    if ($stockCmp !== 0) {
                        return $stockCmp;
                    }

                    return strcmp((string) data_get($a, 'nama_brng', ''), (string) data_get($b, 'nama_brng', ''));
                })
                ->take(10)
                ->map(function ($row): array {
                    $current = (float) data_get($row, 'saat_ini', 0);
                    $minimal = (float) data_get($row, 'minimal', 0);
                    $deficit = (float) data_get($row, 'kekurangan', max(0, $minimal - $current));
                    $status = (string) data_get($row, 'status_stok', $current <= 0 ? 'Stok Habis' : ($current < $minimal ? 'Di Bawah Minimal' : 'Tepat Batas Minimal'));
                    $tone = $status === 'Stok Habis' ? 'danger' : ($status === 'Di Bawah Minimal' ? 'warning' : 'info');
                    $satuan = (string) data_get($row, 'satuan', '');
                    $code = (string) data_get($row, 'kode_brng', '');
                    $location = (string) data_get($row, 'lokasi', '');

                    return [
                        'label' => (string) data_get($row, 'nama_brng', '-'),
                        'code' => $code,
                        'subtitle' => trim(($code !== '' ? "{$code} · " : '').($location !== '' ? $location : 'Stok depo')),
                        'value' => $current,
                        'minimal' => $minimal,
                        'kekurangan' => $deficit,
                        'satuan' => $satuan !== '-' ? $satuan : '',
                        'status' => $status,
                        'statusTone' => $tone,
                    ];
                })
                ->values();

            return [
                'cardKind' => 'darurat-stok',
                'chartTitle' => $title,
                'chartFormat' => 'number',
                'valueLabel' => 'Stok Saat Ini',
                'topRows' => $topRows,
            ];
        }

        if ($report === 'sisa-stok' && $this->hasColumn($columns, 'lokasi') && $this->hasColumn($columns, 'nilai_aset')) {
            $topRows = $rows
                ->sortByDesc(fn ($row) => (float) data_get($row, 'nilai_aset', 0))
                ->take(10)
                ->map(function ($row): array {
                    $stok = (float) data_get($row, 'stok', 0);
                    $items = (int) data_get($row, 'jumlah_item', 0);

                    return [
                        'label' => (string) data_get($row, 'lokasi', '-'),
                        'subtitle' => number_format($items, 0, ',', '.').' item · Stok '.number_format($stok, 0, ',', '.'),
                        'value' => (float) data_get($row, 'nilai_aset', 0),
                        'secondaryValue' => $stok,
                        'secondaryLabel' => 'Total Stok',
                        'secondaryFormat' => 'number',
                        'itemCount' => $items,
                    ];
                })
                ->values();

            return [
                'cardKind' => 'sisa-stok',
                'chartTitle' => $title,
                'chartFormat' => 'currency',
                'valueLabel' => 'Nilai Aset',
                'topRows' => $topRows,
            ];
        }

        if ($report === 'kedaluwarsa' && $this->hasColumn($columns, 'nama_brng') && $this->hasColumn($columns, 'sisa')) {
            $topRows = $rows
                ->sortBy(fn ($row) => (int) data_get($row, 'sisa_hari', 9999))
                ->take(10)
                ->map(function ($row): array {
                    $kode = trim((string) data_get($row, 'kode_brng', ''));
                    $nama = trim((string) data_get($row, 'nama_brng', '-'));
                    $sisaHari = (int) data_get($row, 'sisa_hari', 0);
                    $batch = trim((string) data_get($row, 'no_batch', '-'));
                    $exp = trim((string) data_get($row, 'tgl_kadaluarsa', '-'));
                    $lokasi = trim((string) data_get($row, 'lokasi', ''));
                    $satuan = trim((string) data_get($row, 'satuan', ''));
                    $status = $sisaHari <= 0
                        ? 'Kedaluwarsa'
                        : ($sisaHari <= 30 ? "Kritis ({$sisaHari} hr)" : ($sisaHari <= 60 ? "Waspada ({$sisaHari} hr)" : "Pantau ({$sisaHari} hr)"));
                    $tone = $sisaHari <= 30 ? 'danger' : ($sisaHari <= 60 ? 'warning' : 'info');

                    return [
                        'label' => $kode !== '' ? "{$kode} - {$nama}" : $nama,
                        'subtitle' => "Batch {$batch} · Exp {$exp}".($lokasi !== '' ? " · {$lokasi}" : ''),
                        'value' => (float) data_get($row, 'sisa', 0),
                        'satuan' => $satuan !== '-' ? $satuan : '',
                        'sisaHari' => $sisaHari,
                        'status' => $status,
                        'statusTone' => $tone,
                    ];
                })
                ->values();

            return [
                'cardKind' => 'kedaluwarsa',
                'chartTitle' => $title,
                'chartFormat' => 'number',
                'valueLabel' => 'Sisa Kuantitas',
                'topRows' => $topRows,
            ];
        }

        if (in_array($report, ['obat-per-poli', 'obat-per-dokter'], true) && $this->hasColumn($columns, 'unit') && $this->hasColumn($columns, 'nama_brng')) {
            $topRows = $rows
                ->sortByDesc(fn ($row) => (float) data_get($row, 'jumlah', 0))
                ->take(10)
                ->map(function ($row) use ($report): array {
                    $unit = trim((string) data_get($row, 'unit', '-'));
                    $nama = trim((string) data_get($row, 'nama_brng', '-'));
                    $kodeBrng = trim((string) data_get($row, 'kode_brng', ''));
                    $satuan = trim((string) data_get($row, 'satuan', ''));
                    $prefix = $report === 'obat-per-poli' ? 'Poliklinik' : 'Dokter';

                    return [
                        'label' => $nama,
                        'subtitle' => "{$prefix}: {$unit}".($kodeBrng !== '' ? " · {$kodeBrng}" : ''),
                        'value' => (float) data_get($row, 'jumlah', 0),
                        'secondaryValue' => (float) data_get($row, 'total', 0),
                        'secondaryLabel' => 'Total Nilai',
                        'secondaryFormat' => 'currency',
                        'satuan' => $satuan !== '-' ? $satuan : '',
                    ];
                })
                ->values();

            return [
                'cardKind' => 'obat-per-unit',
                'chartTitle' => $title,
                'chartFormat' => 'number',
                'valueLabel' => 'Jumlah Keluar',
                'topRows' => $topRows,
            ];
        }

        if (in_array($report, ['pemberian-obat', 'hibah', 'penjualan', 'stok-keluar', 'retur-pasien'], true) && $this->hasColumn($columns, 'nama_brng')) {
            $useQuantityPrimary = in_array($report, ['pemberian-obat', 'stok-keluar', 'retur-pasien'], true) && $this->hasColumn($columns, 'jumlah');
            $primaryKey = $useQuantityPrimary ? 'jumlah' : ($this->hasColumn($columns, 'total') ? 'total' : 'jumlah');
            $secondaryKey = $primaryKey === 'jumlah' ? 'total' : 'jumlah';
            $primaryFormat = $formats[$primaryKey] ?? ($primaryKey === 'total' ? 'currency' : 'number');
            $secondaryFormat = $formats[$secondaryKey] ?? ($secondaryKey === 'total' ? 'currency' : 'number');

            $topRows = $rows
                ->sortByDesc(fn ($row) => (float) data_get($row, $primaryKey, 0))
                ->take(10)
                ->map(function ($row) use ($primaryKey, $secondaryKey, $secondaryFormat): array {
                    $kode = trim((string) data_get($row, 'kode_brng', ''));
                    $jenis = trim((string) data_get($row, 'jenis', ''));
                    $satuan = trim((string) data_get($row, 'satuan', ''));
                    $parts = array_filter([$kode, $jenis !== '-' ? $jenis : '']);

                    return [
                        'label' => (string) data_get($row, 'nama_brng', '-'),
                        'subtitle' => implode(' · ', $parts),
                        'value' => (float) data_get($row, $primaryKey, 0),
                        'secondaryValue' => (float) data_get($row, $secondaryKey, 0),
                        'secondaryLabel' => $secondaryKey === 'total' ? 'Total Nilai' : 'Jumlah Keluar',
                        'secondaryFormat' => $secondaryFormat,
                        'satuan' => $satuan !== '-' ? $satuan : '',
                    ];
                })
                ->values();

            return [
                'cardKind' => 'item-transaction',
                'chartTitle' => $title,
                'chartFormat' => $primaryFormat,
                'valueLabel' => $primaryKey === 'jumlah' ? 'Jumlah Keluar' : 'Total Nilai',
                'topRows' => $topRows,
            ];
        }

        if ($report === 'vendor-bulanan' && $this->hasColumn($columns, 'nama_suplier')) {
            $topRows = $rows
                ->sortByDesc(fn ($row) => (float) data_get($row, 'total', 0))
                ->take(10)
                ->map(fn ($row): array => [
                    'label' => (string) data_get($row, 'nama_suplier', '-'),
                    'subtitle' => trim((string) data_get($row, 'kode_suplier', '')),
                    'value' => (float) data_get($row, 'total', 0),
                ])
                ->values();

            return [
                'cardKind' => 'vendor-bulanan',
                'chartTitle' => $title,
                'chartFormat' => 'currency',
                'valueLabel' => 'Total Penerimaan',
                'topRows' => $topRows,
            ];
        }

        $preferredLabel = collect(['nama_brng', 'nama_suplier', 'lokasi', 'unit', 'label'])
            ->first(fn (string $key) => in_array($key, $columns, true));
        $labelKey = $preferredLabel ?? collect($columns)->first(fn ($key) => ! in_array($formats[$key] ?? null, ['number', 'currency'], true));
        $numericKeys = collect($columns)->filter(fn ($key) => in_array($formats[$key] ?? null, ['number', 'currency'], true));
        $valueKey = collect(['total', 'jumlah', 'stok', 'nilai_aset', 'saat_ini', 'sisa', 'total_stok'])
            ->first(fn ($key) => $numericKeys->contains($key)) ?? $numericKeys->first();

        $topRows = $rows
            ->sortByDesc(fn ($row) => (float) data_get($row, $valueKey, 0))
            ->take(10)
            ->map(fn ($row): array => [
                'label' => (string) data_get($row, $labelKey, '-'),
                'value' => (float) data_get($row, $valueKey, 0),
            ])
            ->values();

        return [
            'cardKind' => 'default',
            'chartTitle' => $title,
            'chartFormat' => $formats[$valueKey] ?? 'number',
            'valueLabel' => 'Jumlah',
            'topRows' => $topRows,
        ];
    }

    /**
     * @param  array<int, string>  $columns
     */
    private function hasColumn(array $columns, string $name): bool
    {
        return in_array($name, $columns, true);
    }
}
