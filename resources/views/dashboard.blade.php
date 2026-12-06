@extends('layouts.app')
@section('title', 'Dashboard')
@section('content')
<div data-dashboard-vue-root class="vue-dashboard"><div class="vue-mount-fallback"><strong>Memuat dashboard...</strong><span>Jika tampilan tidak muncul, muat ulang halaman atau periksa koneksi asset aplikasi.</span></div></div>
<script type="application/json" data-dashboard-initial-state>@json($dashboardInitialState, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)</script>

<section class="imn-dashboard-section">
    <div class="service-section-head"><div><span class="eyebrow">INDIKATOR MUTU NASIONAL</span><h2>Ringkasan IMN {{ \Carbon\CarbonImmutable::create($year, $month)->translatedFormat('F Y') }}</h2><p>Data mutu lokal yang diinput Sub Admin Mutu dan langsung aktif pada dashboard.</p></div>@if(auth()->user()->hasPermission('quality-indicator.manage'))<a class="button secondary" href="{{ route('quality-indicators.index', ['period' => sprintf('%04d-%02d', $year, $month)]) }}">Kelola IMN</a>@endif</div>
    @if($qualityIndicators->isEmpty())
        <div class="panel imn-empty">Data Indikator Mutu Nasional untuk periode ini belum tersedia.</div>
    @else
        <div class="imn-dashboard-grid">
        @foreach($qualityIndicators as $indicator)
            <article class="imn-dashboard-card {{ $indicator->target_met ? 'met' : 'unmet' }}"><div class="imn-dashboard-head"><span>{{ $indicator->code }}</span><b>{{ $indicator->target_met ? 'Tercapai' : 'Belum' }}</b></div><h3>{{ $indicator->name }}</h3><div class="imn-dashboard-score"><strong>{{ number_format($indicator->achievement, 2, ',', '.') }}%</strong><small>Target {{ $indicator->target_direction === 'maximum' ? '≤' : '≥' }} {{ number_format((float) $indicator->target, 2, ',', '.') }}%</small></div><div class="imn-dashboard-progress"><span style="width:{{ min(100, $indicator->achievement) }}%"></span></div><p>{{ number_format($indicator->numerator, 0, ',', '.') }} / {{ number_format($indicator->denominator, 0, ',', '.') }}{{ $indicator->notes ? ' · '.$indicator->notes : '' }}</p></article>
        @endforeach
        </div>
    @endif
</section>

@include('partials.quality-survey-dashboard', ['surveys' => $satisfactionSurveys, 'year' => $year, 'acronym' => 'IKM', 'name' => 'Survei Kepuasan Masyarakat', 'eyebrow' => 'SURVEI KEPUASAN MASYARAKAT', 'title' => 'Ringkasan IKM', 'description' => 'Capaian skala 4 dihitung otomatis dari capaian 100 dibagi 25.', 'manageUrl' => route('quality-indicators.satisfaction-surveys.index', ['year' => $year]), 'sectionClass' => 'ikm-summary'])
@include('partials.quality-survey-dashboard', ['surveys' => $serviceQualitySurveys, 'year' => $year, 'acronym' => 'SPKP', 'name' => 'Survei Persepsi Kualitas Pelayanan', 'eyebrow' => 'SURVEI PERSEPSI KUALITAS PELAYANAN', 'title' => 'Ringkasan SPKP', 'description' => 'Persepsi masyarakat terhadap kualitas pelayanan berdasarkan triwulan.', 'manageUrl' => route('quality-indicators.spkp.index', ['year' => $year]), 'sectionClass' => 'spkp-summary'])
@include('partials.quality-survey-dashboard', ['surveys' => $antiCorruptionSurveys, 'year' => $year, 'acronym' => 'SPAK', 'name' => 'Survei Persepsi Anti Korupsi', 'eyebrow' => 'SURVEI PERSEPSI ANTI KORUPSI', 'title' => 'Ringkasan SPAK', 'description' => 'Persepsi masyarakat terhadap layanan yang bersih dan bebas korupsi.', 'manageUrl' => route('quality-indicators.spak.index', ['year' => $year]), 'sectionClass' => 'spak-summary'])
@endsection
