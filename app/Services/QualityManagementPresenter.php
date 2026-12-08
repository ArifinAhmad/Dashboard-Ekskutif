<?php

namespace App\Services;

use Illuminate\Support\Collection;

class QualityManagementPresenter
{
    public function indicator(Collection $rows, string $period): array
    {
        return [
            'mode' => 'indicator', 'title' => 'Indikator Mutu Nasional', 'subtitle' => 'Kelola capaian indikator mutu per bulan.',
            'filter' => ['name' => 'period', 'value' => $period, 'type' => 'month'],
            'rows' => $rows->map(fn ($row) => [
                'id' => $row->id, 'period' => $row->period->format('Y-m'), 'periodLabel' => $row->period->translatedFormat('M Y'),
                'code' => $row->code, 'name' => $row->name, 'numerator' => $row->numerator, 'denominator' => $row->denominator,
                'achievement' => $row->achievement, 'target' => (float) $row->target, 'target_direction' => $row->target_direction,
                'target_met' => $row->target_met, 'notes' => $row->notes,
                'updateUrl' => route('quality-indicators.update', $row), 'deleteUrl' => route('quality-indicators.destroy', $row),
            ])->values(),
            'storeUrl' => route('quality-indicators.store'),
        ];
    }

    public function survey(Collection $rows, int $year, string $type): array
    {
        $config = [
            'ikm' => ['Survei Kepuasan Masyarakat (IKM)', 'quality-indicators.satisfaction-surveys'],
            'spkp' => ['Survei Persepsi Kualitas Pelayanan (SPKP)', 'quality-indicators.spkp'],
            'spak' => ['Survei Persepsi Anti Korupsi (SPAK)', 'quality-indicators.spak'],
        ][$type];

        return [
            'mode' => 'survey', 'surveyType' => $type, 'title' => $config[0], 'subtitle' => 'Kelola capaian per triwulan; skala 4 dihitung otomatis.',
            'filter' => ['name' => 'year', 'value' => $year, 'type' => 'number'],
            'rows' => $rows->map(fn ($row) => [
                'id' => $row->id, 'year' => $row->year, 'quarter' => $row->quarter, 'periodLabel' => $row->period_label,
                'achievement_100' => (float) $row->achievement_100, 'achievement_4' => $row->achievement_4, 'respondents' => $row->respondents,
                'updateUrl' => route($config[1].'.update', $row), 'deleteUrl' => route($config[1].'.destroy', $row),
            ])->values(),
            'storeUrl' => route($config[1].'.store'),
        ];
    }
}
