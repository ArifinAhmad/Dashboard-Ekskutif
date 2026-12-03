@extends('layouts.app')
@section('title', 'Survei Kepuasan Masyarakat')
@section('content')
<div class="page-heading"><div><span class="eyebrow">INPUT MUTU</span><h1>Survei Kepuasan Masyarakat (IKM)</h1><p>Kelola capaian IKM per triwulan. Nilai skala 4 dihitung otomatis dari Capaian 100 ÷ 25.</p></div><span class="status ok">Tahun {{ $year }}</span></div>
@if($errors->any())<div class="alert warning"><strong>Input belum dapat disimpan.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<form class="filter-bar compact-filter" method="GET"><label>Tahun<input type="number" name="year" value="{{ $year }}" min="2000" max="2100"></label><button class="button primary" type="submit">Tampilkan</button></form>
<div class="quality-list-toolbar"><div><span class="eyebrow">DATA TERSIMPAN</span><strong>Survei Kepuasan Masyarakat {{ $year }}</strong></div><button class="button primary" type="button" data-modal-open="create-ikm">Tambah Data</button></div>
<dialog id="create-ikm" class="app-modal quality-edit-modal" @if($errors->any()) data-modal-auto-open @endif>
    <div class="modal-card"><div class="modal-head"><div><span class="eyebrow">INPUT BARU</span><h2>Tambah Survei IKM</h2></div><button type="button" data-modal-close aria-label="Tutup">×</button></div><div class="modal-body">
    <form class="imn-form imn-form-vertical compact" method="POST" action="{{ route('quality-indicators.satisfaction-surveys.store') }}" data-ikm-form>@csrf
        <label><span>1. Tahun</span><input type="number" name="year" value="{{ old('year', $year) }}" min="2000" max="2100" required></label>
        <label><span>2. Periode</span><select name="quarter" required><option value="1" @selected(old('quarter') == 1)>Triwulan I</option><option value="2" @selected(old('quarter') == 2)>Triwulan II</option><option value="3" @selected(old('quarter') == 3)>Triwulan III</option><option value="4" @selected(old('quarter') == 4)>Triwulan IV</option></select></label>
        <label><span>3. Capaian (100)</span><input type="number" name="achievement_100" value="{{ old('achievement_100', 0) }}" min="0" max="100" step="0.01" required data-ikm-achievement></label>
        <label><span>4. Capaian (Skala 4)</span><input type="text" value="{{ number_format((float) old('achievement_100', 0) / 25, 2, ',', '.') }}" readonly aria-readonly="true" data-ikm-scale><small>Dihitung otomatis dan tidak dapat diubah manual.</small></label>
        <label><span>5. Jumlah Responden</span><input type="number" name="respondents" value="{{ old('respondents', 0) }}" min="0" max="10000000" required></label>
        <div class="imn-form-actions"><button class="button primary" type="submit">Simpan Survei</button></div>
    </form>
    </div></div>
</dialog>
@include('quality-indicators.partials.survey-table', ['surveys' => $satisfactionSurveys, 'tableTitle' => 'Survei Kepuasan Masyarakat '.$year, 'routePrefix' => 'quality-indicators.satisfaction-surveys', 'modalPrefix' => 'edit-ikm', 'emptyMessage' => 'Belum ada Survei Kepuasan Masyarakat untuk tahun '.$year.'.'])
@endsection
