<?php

namespace App\Http\Controllers;

use App\Services\AuditService;
use App\Services\IncrementalCacheService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class IncrementalCacheController extends Controller
{
    public function __construct(private IncrementalCacheService $incremental) {}

    /**
     * Ringkasan status watermark & jumlah baris pada Redis untuk semua dataset.
     */
    public function status(): JsonResponse
    {
        return response()->json([
            'enabled' => (bool) config('simrs.incremental_enabled', true),
            'interval_minutes' => (int) config('simrs.incremental_sync_interval_minutes', 10),
            'datasets' => $this->incremental->status(),
        ]);
    }

    /**
     * Fast Data Retrieval: membaca data langsung dari Redis Hash (sub-millisecond).
     * Otomatis memicu initial load bila cache kosong/ter-flush.
     */
    public function show(Request $request, string $dataset): JsonResponse
    {
        abort_unless(array_key_exists($dataset, $this->incremental->datasets()), 404, 'Dataset tidak ditemukan.');

        $validated = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:5000'],
        ]);

        try {
            $payload = $this->incremental->getAllData($dataset, array_filter([
                'from' => $validated['from'] ?? null,
                'to' => $validated['to'] ?? null,
                'limit' => isset($validated['limit']) ? (int) $validated['limit'] : 500,
            ], fn ($value) => $value !== null));

            return response()->json($payload);
        } catch (\Throwable $exception) {
            return response()->json([
                'dataset' => $dataset,
                'source' => 'unavailable',
                'message' => 'Sumber data sementara tidak tersedia.',
                'count' => 0,
                'data' => [],
            ], 503);
        }
    }

    /**
     * Trigger manual Delta Sync oleh administrator.
     */
    public function sync(Request $request, AuditService $audit): JsonResponse
    {
        $validated = $request->validate([
            'dataset' => ['nullable', 'string'],
        ]);
        $dataset = $validated['dataset'] ?? null;
        if ($dataset !== null) {
            abort_unless(array_key_exists($dataset, $this->incremental->datasets()), 404, 'Dataset tidak ditemukan.');
        }

        $result = $this->incremental->syncDeltaData($dataset);
        $audit->record($request, 'incremental_cache.sync', 'administration', ['dataset' => $dataset ?? 'all']);

        return response()->json([
            'message' => 'Sinkronisasi delta cache inkremental selesai.',
            'result' => $result,
        ]);
    }

    /**
     * Reset penuh cache (Force Refresh) oleh administrator.
     */
    public function forceRefresh(Request $request, AuditService $audit): JsonResponse
    {
        $validated = $request->validate([
            'dataset' => ['nullable', 'string'],
        ]);
        $dataset = $validated['dataset'] ?? null;
        if ($dataset !== null) {
            abort_unless(array_key_exists($dataset, $this->incremental->datasets()), 404, 'Dataset tidak ditemukan.');
        }

        $result = $this->incremental->forceRefresh($dataset);
        $audit->record($request, 'incremental_cache.force_refresh', 'administration', ['dataset' => $dataset ?? 'all']);

        return response()->json([
            'message' => 'Force refresh cache inkremental selesai.',
            'result' => $result,
        ]);
    }
}
