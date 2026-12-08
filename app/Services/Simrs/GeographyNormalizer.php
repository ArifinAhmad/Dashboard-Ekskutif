<?php

namespace App\Services\Simrs;

use Illuminate\Support\Collection;

class GeographyNormalizer
{
    /**
     * Exact sentinel labels produced by queries that must stay untouched.
     */
    private const PRESERVED_LABELS = [
        'Luar Nusa Tenggara Barat',
        'NTB - Kabupaten Tidak Diketahui',
    ];

    /**
     * Canonical NTB regency/city patterns (specific patterns must precede broader ones).
     *
     * @var array<int, array{pattern: string, canonical: string}>
     */
    private const CANONICAL_PATTERNS = [
        ['pattern' => '/(?<![a-z0-9])(?:kota\s+|kodya\s+|kotamadya\s+|kab(?:upaten)?\.?\s+)?mataram(?![a-z0-9])|\bmtr\b/i', 'canonical' => 'Kota Mataram'],
        ['pattern' => '/(?<![a-z0-9])(?:kab(?:upaten)?\.?\s+)?(?:lombok\s*timur|lotim)(?![a-z0-9])/i', 'canonical' => 'Lombok Timur'],
        ['pattern' => '/(?<![a-z0-9])(?:kab(?:upaten)?\.?\s+)?(?:lombok\s*barat|lobar)(?![a-z0-9])/i', 'canonical' => 'Lombok Barat'],
        ['pattern' => '/(?<![a-z0-9])(?:kab(?:upaten)?\.?\s+)?(?:lombok\s*tengah|loteng)(?![a-z0-9])/i', 'canonical' => 'Lombok Tengah'],
        ['pattern' => '/(?<![a-z0-9])(?:kab(?:upaten)?\.?\s+)?(?:lombok\s*utara|k\s*l\s*u|lotara|lobut)(?![a-z0-9])/i', 'canonical' => 'Lombok Utara'],
        ['pattern' => '/(?<![a-z0-9])(?:kab(?:upaten)?\.?\s+)?(?:sumbawa\s*barat|k\s*s\s*b)(?![a-z0-9])/i', 'canonical' => 'Sumbawa Barat'],
        ['pattern' => '/(?<![a-z0-9])(?:kab(?:upaten)?\.?\s+)?(?:sumbawa\s*besar|sumbawa|sbw)(?![a-z0-9])/i', 'canonical' => 'Sumbawa'],
        ['pattern' => '/(?<![a-z0-9])(?:kab(?:upaten)?\.?\s+)?(?:dompu|dmp)(?![a-z0-9])/i', 'canonical' => 'Dompu'],
        ['pattern' => '/(?<![a-z0-9])(?:kota|kodya|kotamadya)\s*bima(?![a-z0-9])/i', 'canonical' => 'Kota Bima'],
        ['pattern' => '/(?<![a-z0-9])(?:kab(?:upaten)?\.?\s+)?bima(?![a-z0-9])/i', 'canonical' => 'Bima'],
    ];

    /**
     * Common non-NTB city/regency aliases frequently entered with inconsistent spelling in SIMRS.
     *
     * @var array<string, string>
     */
    private const COMMON_ALIASES = [
        'DENPASAR' => 'Kota Denpasar',
        'KOTA DENPASAR' => 'Kota Denpasar',
        'DPS' => 'Kota Denpasar',
        'SURABAYA' => 'Kota Surabaya',
        'KOTA SURABAYA' => 'Kota Surabaya',
        'SBY' => 'Kota Surabaya',
        'YOGYAKARTA' => 'Kota Yogyakarta',
        'KOTA YOGYAKARTA' => 'Kota Yogyakarta',
        'JOGJA' => 'Kota Yogyakarta',
        'JOGJAKARTA' => 'Kota Yogyakarta',
        'MAKASSAR' => 'Kota Makassar',
        'KOTA MAKASSAR' => 'Kota Makassar',
        'UJUNG PANDANG' => 'Kota Makassar',
        'JAKARTA' => 'DKI Jakarta',
        'DKI JAKARTA' => 'DKI Jakarta',
        'KOTA JAKARTA' => 'DKI Jakarta',
        'SOLO' => 'Kota Surakarta',
        'SURAKARTA' => 'Kota Surakarta',
        'KOTA SURAKARTA' => 'Kota Surakarta',
        'BALIKPAPAN' => 'Kota Balikpapan',
        'KOTA BALIKPAPAN' => 'Kota Balikpapan',
        'SAMARINDA' => 'Kota Samarinda',
        'KOTA SAMARINDA' => 'Kota Samarinda',
        'BANJARMASIN' => 'Kota Banjarmasin',
        'KOTA BANJARMASIN' => 'Kota Banjarmasin',
        'PALU' => 'Kota Palu',
        'KOTA PALU' => 'Kota Palu',
        'MANADO' => 'Kota Manado',
        'KOTA MANADO' => 'Kota Manado',
        'MEDAN' => 'Kota Medan',
        'KOTA MEDAN' => 'Kota Medan',
        'PALEMBANG' => 'Kota Palembang',
        'KOTA PALEMBANG' => 'Kota Palembang',
        'PEKANBARU' => 'Kota Pekanbaru',
        'KOTA PEKANBARU' => 'Kota Pekanbaru',
        'BATAM' => 'Kota Batam',
        'KOTA BATAM' => 'Kota Batam',
        'BANDAR LAMPUNG' => 'Kota Bandar Lampung',
        'KOTA BANDAR LAMPUNG' => 'Kota Bandar Lampung',
    ];

    /**
     * Regions where Regency (Kabupaten) and City (Kota) are distinct administrative areas
     * and must not collapse a bare name into the "Kota ..." form during dataset-level merging.
     *
     * @var array<int, string>
     */
    private const DISTINCT_REGENCY_CITY_NAMES = [
        'Bima',
    ];

    /**
     * Uppercase acronyms preserved when title-casing generic region names.
     *
     * @var array<int, string>
     */
    private const UPPERCASE_TOKENS = ['DKI', 'DIY', 'NTB', 'NTT', 'NAD'];

    public function normalize(?string $raw): string
    {
        $trimmed = trim((string) $raw);
        if ($trimmed === '') {
            return 'Tidak diketahui';
        }

        foreach (self::PRESERVED_LABELS as $preserved) {
            if (strcasecmp($trimmed, $preserved) === 0) {
                return $preserved;
            }
        }

        $collapsed = preg_replace('/\s+/u', ' ', $trimmed) ?? $trimmed;
        $upperPlain = mb_strtoupper($collapsed, 'UTF-8');

        if (in_array($upperPlain, ['-', '--', '---', '0', 'NULL', 'N/A', 'NA', 'NONE', 'TIDAK DIKETAHUI', 'UNKNOWN', 'TIDAK ADA'], true)) {
            return 'Tidak diketahui';
        }

        $withoutProvince = preg_replace(
            '/(?:[,\-\/\(\[]+\s*|\s+)(?:prov(?:insi)?\.?\s+)?(?:nusa\s+tenggara\s+barat|ntb)[\)\]]*$/iu',
            '',
            $collapsed
        ) ?? $collapsed;
        $cleaned = trim(preg_replace('/[\.\-_\/\(\)\[\],]+/u', ' ', $withoutProvince) ?? $withoutProvince);
        $cleaned = trim(preg_replace('/\s+/u', ' ', $cleaned) ?? $cleaned);

        if ($cleaned === '') {
            return 'Tidak diketahui';
        }

        foreach (self::CANONICAL_PATTERNS as $rule) {
            if (preg_match($rule['pattern'], $cleaned) === 1) {
                return $rule['canonical'];
            }
        }

        $upperCleaned = mb_strtoupper($cleaned, 'UTF-8');
        if (isset(self::COMMON_ALIASES[$upperCleaned])) {
            return self::COMMON_ALIASES[$upperCleaned];
        }

        $isCity = (bool) preg_match('/^(?:kota\s+adm(?:inistrasi)?|kota|kodya|kotamadya|pemkot)\s+/iu', $cleaned);
        $stripped = preg_replace(
            '/^(?:kabupaten|kab|pemkab|pemda|daerah\s+tingkat\s+ii|dati\s+ii|kota\s+adm(?:inistrasi)?|kota|kodya|kotamadya|pemkot)\s+/iu',
            '',
            $cleaned
        ) ?? $cleaned;
        $stripped = trim(preg_replace('/\s+/u', ' ', $stripped) ?? $stripped);

        if ($stripped === '') {
            return 'Tidak diketahui';
        }

        $upperStripped = mb_strtoupper($stripped, 'UTF-8');
        if (isset(self::COMMON_ALIASES[$upperStripped])) {
            return self::COMMON_ALIASES[$upperStripped];
        }

        $formatted = $this->formatTitle($stripped);

        return $isCity ? 'Kota '.$formatted : $formatted;
    }

    /**
     * Normalize and merge patient totals for rows sharing equivalent geographic names.
     *
     * @param  iterable<int, object|array<string, mixed>>  $rows
     * @return Collection<int, object>
     */
    public function aggregate(iterable $rows, ?int $limit = null): Collection
    {
        $entries = [];

        foreach ($rows as $row) {
            $rawLabel = (string) (is_array($row) ? ($row['label'] ?? '') : ($row->label ?? ''));
            $total = (int) (is_array($row) ? ($row['total'] ?? 0) : ($row->total ?? 0));

            if ($total <= 0) {
                continue;
            }

            $normalized = $this->normalize($rawLabel);
            $hasExplicitRegencyPrefix = $this->hasExplicitRegencyPrefix($rawLabel);

            if (! isset($entries[$normalized])) {
                $entries[$normalized] = [
                    'label' => $normalized,
                    'total' => 0,
                    'explicit_regency' => false,
                ];
            }

            $entries[$normalized]['total'] += $total;
            $entries[$normalized]['explicit_regency'] = $entries[$normalized]['explicit_regency'] || $hasExplicitRegencyPrefix;
        }

        // Dataset-level consolidation: if both a bare name "X" (without explicit "Kab./Kabupaten" prefix)
        // and "Kota X" appear in the same dataset, merge "X" into "Kota X" (except known distinct pairs like Bima).
        foreach (array_keys($entries) as $label) {
            if (! str_starts_with($label, 'Kota ')) {
                continue;
            }

            $base = substr($label, 5);
            if ($base === '' || in_array($base, self::DISTINCT_REGENCY_CITY_NAMES, true)) {
                continue;
            }

            if (isset($entries[$base]) && ! $entries[$base]['explicit_regency']) {
                $entries[$label]['total'] += $entries[$base]['total'];
                unset($entries[$base]);
            }
        }

        $aggregated = collect($entries)
            ->map(fn (array $item) => (object) ['label' => $item['label'], 'total' => $item['total']])
            ->sort(function (object $left, object $right): int {
                $comparison = $right->total <=> $left->total;

                return $comparison !== 0 ? $comparison : strnatcasecmp($left->label, $right->label);
            })
            ->values();

        return $limit !== null ? $aggregated->take($limit)->values() : $aggregated;
    }

    private function hasExplicitRegencyPrefix(string $raw): bool
    {
        return (bool) preg_match('/^\s*(?:kabupaten|kab\.?|pemkab)\s+/iu', $raw);
    }

    private function formatTitle(string $value): string
    {
        $words = preg_split('/\s+/u', mb_strtolower($value, 'UTF-8')) ?: [];

        return implode(' ', array_map(function (string $word): string {
            $upper = mb_strtoupper($word, 'UTF-8');
            if (in_array($upper, self::UPPERCASE_TOKENS, true)) {
                return $upper;
            }

            return mb_strtoupper(mb_substr($word, 0, 1, 'UTF-8'), 'UTF-8').mb_substr($word, 1, null, 'UTF-8');
        }, $words));
    }
}
