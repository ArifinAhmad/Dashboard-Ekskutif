<?php

use App\Http\Controllers\Admin\AccessManagementController;
use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\BrandingController;
use App\Http\Controllers\Admin\DashboardSettingsController;
use App\Http\Controllers\AntiCorruptionPerceptionSurveyController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BrandingAssetController;
use App\Http\Controllers\CommunitySatisfactionSurveyController;
use App\Http\Controllers\ComplaintManagementReportController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\IncrementalCacheController;
use App\Http\Controllers\InnovationDataController;
use App\Http\Controllers\QualityIndicatorController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ServiceQualityPerceptionSurveyController;
use App\Http\Controllers\SupportDashboardController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');
Route::get('/branding/logo', BrandingAssetController::class)->name('branding.logo');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store'])->middleware('throttle:login')->name('login.store');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'destroy'])->name('logout');
    Route::get('/dashboard', DashboardController::class)->middleware('permission:dashboard.view')->name('dashboard');
    Route::get('/dashboard/data', [DashboardController::class, 'data'])->middleware('permission:dashboard.view')->name('dashboard.data');
    Route::get('/cache-inkremental/status', [IncrementalCacheController::class, 'status'])->middleware('permission:dashboard.view')->name('incremental-cache.status');
    Route::get('/cache-inkremental/{dataset}', [IncrementalCacheController::class, 'show'])->middleware('permission:dashboard.view')->name('incremental-cache.show');
    Route::get('/penunjang', SupportDashboardController::class)->name('support.dashboard');
    Route::get('/laporan/{module}/{report}', [ReportController::class, 'show'])->name('reports.show');
    Route::get('/laporan/{module}/{report}/data', [ReportController::class, 'data'])->name('reports.data');
    Route::get('/laporan/{module}/{report}/ekspor', [ReportController::class, 'export'])->name('reports.export');
    Route::get('/laporan/{module}/{report}/ekspor-pdf', [ReportController::class, 'exportPdf'])->name('reports.export.pdf');
    Route::prefix('indikator-mutu')->middleware('permission:quality-indicator.manage')->name('quality-indicators.')->group(function () {
        Route::get('/', [QualityIndicatorController::class, 'index'])->name('index');
        Route::post('/', [QualityIndicatorController::class, 'store'])->name('store');
        Route::put('/{qualityIndicator}', [QualityIndicatorController::class, 'update'])->name('update');
        Route::delete('/{qualityIndicator}', [QualityIndicatorController::class, 'destroy'])->name('destroy');
        Route::get('/survei-kepuasan', [CommunitySatisfactionSurveyController::class, 'index'])->name('satisfaction-surveys.index');
        Route::post('/survei-kepuasan', [CommunitySatisfactionSurveyController::class, 'store'])->name('satisfaction-surveys.store');
        Route::put('/survei-kepuasan/{satisfactionSurvey}', [CommunitySatisfactionSurveyController::class, 'update'])->name('satisfaction-surveys.update');
        Route::delete('/survei-kepuasan/{satisfactionSurvey}', [CommunitySatisfactionSurveyController::class, 'destroy'])->name('satisfaction-surveys.destroy');
        Route::get('/spkp', [ServiceQualityPerceptionSurveyController::class, 'index'])->name('spkp.index');
        Route::post('/spkp', [ServiceQualityPerceptionSurveyController::class, 'store'])->name('spkp.store');
        Route::put('/spkp/{spkpSurvey}', [ServiceQualityPerceptionSurveyController::class, 'update'])->name('spkp.update');
        Route::delete('/spkp/{spkpSurvey}', [ServiceQualityPerceptionSurveyController::class, 'destroy'])->name('spkp.destroy');
        Route::get('/spak', [AntiCorruptionPerceptionSurveyController::class, 'index'])->name('spak.index');
        Route::post('/spak', [AntiCorruptionPerceptionSurveyController::class, 'store'])->name('spak.store');
        Route::put('/spak/{spakSurvey}', [AntiCorruptionPerceptionSurveyController::class, 'update'])->name('spak.update');
        Route::delete('/spak/{spakSurvey}', [AntiCorruptionPerceptionSurveyController::class, 'destroy'])->name('spak.destroy');
        Route::get('/upp', [ComplaintManagementReportController::class, 'index'])->name('upp.index');
        Route::get('/upp/data', [ComplaintManagementReportController::class, 'data'])->name('upp.data');
        Route::post('/upp', [ComplaintManagementReportController::class, 'store'])->name('upp.store');
        Route::put('/upp/{uppReport}', [ComplaintManagementReportController::class, 'update'])->name('upp.update');
        Route::delete('/upp/{uppReport}', [ComplaintManagementReportController::class, 'destroy'])->name('upp.destroy');
    });
    Route::prefix('input-inovasi')->middleware('permission:innovation.manage,quality-indicator.manage')->name('innovations.')->group(function () {
        Route::get('/{type}', [InnovationDataController::class, 'index'])->name('index');
        Route::post('/{type}', [InnovationDataController::class, 'store'])->name('store');
        Route::put('/{type}/{record}', [InnovationDataController::class, 'update'])->name('update');
        Route::delete('/{type}/{record}', [InnovationDataController::class, 'destroy'])->name('destroy');
        Route::get('/{type}/ekspor-excel', [InnovationDataController::class, 'exportExcel'])->name('export.excel');
        Route::get('/{type}/ekspor-csv', [InnovationDataController::class, 'exportCsv'])->name('export.csv');
    });
    Route::prefix('administrasi')->middleware('permission:admin.manage')->name('admin.')->group(function () {
        Route::get('/akses', [AccessManagementController::class, 'index'])->name('access.index');
        Route::post('/pengguna', [AccessManagementController::class, 'storeUser'])->name('users.store');
        Route::put('/pengguna/{user}/akses', [AccessManagementController::class, 'updateUser'])->name('users.access.update');
        Route::delete('/pengguna/{user}', [AccessManagementController::class, 'destroyUser'])->name('users.destroy');
        Route::post('/role', [AccessManagementController::class, 'storeRole'])->name('roles.store');
        Route::put('/role/{role}', [AccessManagementController::class, 'updateRole'])->name('roles.update');
        Route::delete('/role/{role}', [AccessManagementController::class, 'destroyRole'])->name('roles.destroy');
        Route::get('/branding', [BrandingController::class, 'edit'])->name('branding.edit');
        Route::put('/branding', [BrandingController::class, 'update'])->name('branding.update');
        Route::get('/pengaturan-dashboard', [DashboardSettingsController::class, 'edit'])->name('dashboard-settings.edit');
        Route::put('/pengaturan-dashboard', [DashboardSettingsController::class, 'update'])->name('dashboard-settings.update');
        Route::put('/target-dashboard', [DashboardSettingsController::class, 'updateTarget'])->name('dashboard-targets.update');
        Route::get('/log-aktivitas', ActivityLogController::class)->name('activity-logs.index');
        Route::post('/cache-inkremental/sync', [IncrementalCacheController::class, 'sync'])->name('incremental-cache.sync');
        Route::post('/cache-inkremental/refresh', [IncrementalCacheController::class, 'forceRefresh'])->name('incremental-cache.refresh');
    });
});
