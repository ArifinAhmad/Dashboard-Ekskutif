<?php

namespace Tests\Unit;

use Tests\TestCase;

class NavigationCatalogTest extends TestCase
{
    public function test_navigation_maps_every_report_exactly_once(): void
    {
        $this->assertSame(['pelayanan', 'penunjang', 'tata-usaha', 'mutu'], array_keys(config('navigation')));

        $mappedReports = collect(config('navigation'))->flatMap(function (array $group) {
            return collect($group['modules'])->flatMap(function (array $selection, string $moduleKey) {
                $reports = collect(config("reports.{$moduleKey}.reports"));

                if (isset($selection['only'])) {
                    $reports = $reports->only($selection['only']);
                }
                if (isset($selection['except'])) {
                    $reports = $reports->except($selection['except']);
                }

                return $reports->keys()->map(fn (string $reportKey) => "{$moduleKey}/{$reportKey}");
            });
        });

        $catalogReports = collect(config('reports'))->flatMap(
            fn (array $module, string $moduleKey) => collect($module['reports'])->keys()->map(
                fn (string $reportKey) => "{$moduleKey}/{$reportKey}"
            )
        );

        $this->assertCount($mappedReports->unique()->count(), $mappedReports, 'Ada laporan yang dipetakan lebih dari sekali.');
        $this->assertEqualsCanonicalizing($catalogReports->all(), $mappedReports->all());
    }
}
