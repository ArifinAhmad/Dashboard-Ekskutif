@extends('layouts.app')
@section('title', 'Survei Persepsi Kualitas Pelayanan')
@section('content')
<div class="page-heading"><div><span class="eyebrow">INPUT MUTU</span><h1>SURVEI PERSEPSI KUALITAS PELAYANAN (SPKP)</h1><p>Kelola capaian persepsi kualitas pelayanan per triwulan. Nilai skala 4 dihitung otomatis dari Capaian 100 ÷ 25.</p></div><span class="status ok">Tahun {{ $year }}</span></div>
@if($errors->any())<div class="alert warning"><strong>Input belum dapat disimpan.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<form class="filter-bar compact-filter" method="GET"><label>Tahun<input type="number" name="year" value="{{ $year }}" min="2000" max="2100"></label><button class="button primary" type="submit">Tampilkan</button></form>

<div class="quality-list-toolbar"><div><span class="eyebrow">DATA TERSIMPAN</span><strong>Survei Persepsi Kualitas Pelayanan {{ $year }}</strong></div><button class="button primary" type="button" data-modal-open="create-spkp">Tambah Data</button></div>
<dialog id="create-spkp" class="app-modal quality-edit-modal" @if($errors->any()) data-modal-auto-open @endif>
    <div class="modal-card"><div class="modal-head"><div><span class="eyebrow">INPUT BARU</span><h2>Tambah Data SPKP</h2></div><button type="button" data-modal-close aria-label="Tutup">×</button></div><div class="modal-body">
    <form class="imn-form imn-form-vertical compact" method="POST" action="{{ route('quality-indicators.spkp.store') }}" data-scale-form>@csrf
        <label><span>1. Tahun</span><input type="number" name="year" value="{{ old('year', $year) }}" min="2000" max="2100" required></label>
        <label><span>2. Periode</span><select name="quarter" required><option value="1" @selected(old('quarter') == 1)>Triwulan I</option><option value="2" @selected(old('quarter') == 2)>Triwulan II</option><option value="3" @selected(old('quarter') == 3)>Triwulan III</option><option value="4" @selected(old('quarter') == 4)>Triwulan IV</option></select></label>
        <label><span>3. Capaian (100)</span><input type="number" name="achievement_100" value="{{ old('achievement_100', 0) }}" min="0" max="100" step="0.01" required data-scale-source></label>
        <label><span>4. Capaian (Skala 4)</span><input type="text" value="{{ number_format((float) old('achievement_100', 0) / 25, 2, ',', '.') }}" readonly aria-readonly="true" data-scale-result><small>Dihitung otomatis dan tidak dapat diubah manual.</small></label>
        <label><span>5. Jml. Responden</span><input type="number" name="respondents" value="{{ old('respondents', 0) }}" min="0" max="10000000" required></label>
        <div class="imn-form-actions"><button class="button primary" type="submit">Simpan</button></div>
    </form>
    </div></div>
</dialog>

@include('quality-indicators.partials.survey-table', ['surveys' => $surveys, 'tableTitle' => 'Survei Persepsi Kualitas Pelayanan '.$year, 'routePrefix' => 'quality-indicators.spkp', 'modalPrefix' => 'edit-spkp', 'emptyMessage' => 'Belum ada data SPKP untuk tahun '.$year.'.'])
@endsection
