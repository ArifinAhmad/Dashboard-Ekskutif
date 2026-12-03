@extends('layouts.app')
@section('title', 'Indikator Mutu Nasional')
@section('content')
<div class="page-heading"><div><span class="eyebrow">SUB ADMIN MUTU</span><h1>Indikator Mutu Nasional</h1><p>Input indikator langsung aktif dan ditampilkan pada dashboard utama. Data disimpan pada database aplikasi, bukan SIMRS.</p></div><span class="status ok">Periode {{ $period->translatedFormat('F Y') }}</span></div>

@if($errors->any())<div class="alert warning"><strong>Input belum dapat disimpan.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

<form class="filter-bar compact-filter" method="GET"><label>Periode<input type="month" name="period" value="{{ $period->format('Y-m') }}"></label><button class="button primary" type="submit">Tampilkan</button></form>

<div class="quality-list-toolbar"><div><span class="eyebrow">DATA TERSIMPAN</span><strong>Indikator Mutu Nasional {{ $period->translatedFormat('F Y') }}</strong></div><button class="button primary" type="button" data-modal-open="create-imn">Tambah Data</button></div>
<dialog id="create-imn" class="app-modal quality-edit-modal" @if($errors->any()) data-modal-auto-open @endif>
    <div class="modal-card"><div class="modal-head"><div><span class="eyebrow">INPUT BARU</span><h2>Tambah Indikator Mutu Nasional</h2></div><button type="button" data-modal-close aria-label="Tutup">×</button></div><div class="modal-body">
    <form class="imn-form imn-form-vertical compact" method="POST" action="{{ route('quality-indicators.store') }}">@csrf
        <label><span>1. Periode</span><input type="month" name="period" value="{{ old('period', $period->format('Y-m')) }}" required></label>
        <label><span>2. Kode Indikator</span><input type="text" name="code" value="{{ old('code') }}" maxlength="50" placeholder="Contoh: INM-01" required></label>
        <label><span>3. Nama Indikator</span><input type="text" name="name" value="{{ old('name') }}" maxlength="255" placeholder="Masukkan nama indikator mutu nasional" required></label>
        <label><span>4. Numerator</span><input type="number" name="numerator" value="{{ old('numerator', 0) }}" min="0" placeholder="Jumlah kejadian yang memenuhi indikator" required><small>Jumlah bagian yang memenuhi kriteria indikator.</small></label>
        <label><span>5. Denominator</span><input type="number" name="denominator" value="{{ old('denominator', 1) }}" min="1" placeholder="Jumlah seluruh populasi yang dinilai" required><small>Jumlah seluruh populasi yang menjadi dasar perhitungan.</small></label>
        <label><span>6. Target (%)</span><input type="number" name="target" value="{{ old('target', 100) }}" min="0" max="100" step="0.01" placeholder="0 - 100" required></label>
        <label><span>7. Arah Target</span><select name="target_direction" required><option value="minimum" @selected(old('target_direction', 'minimum') === 'minimum')>Minimal — capaian harus sama atau lebih besar</option><option value="maximum" @selected(old('target_direction') === 'maximum')>Maksimal — capaian harus sama atau lebih kecil</option></select></label>
        <label><span>8. Catatan</span><textarea name="notes" maxlength="2000" rows="4" placeholder="Tambahkan keterangan atau catatan pendukung bila diperlukan">{{ old('notes') }}</textarea></label>
        <div class="imn-form-actions"><button class="button primary" type="submit">Simpan Indikator</button></div>
    </form>
    </div></div>
</dialog>

<section class="panel quality-data-table-panel">
    <div class="panel-head"><div><span class="eyebrow">DAFTAR DATA</span><h2>Indikator Mutu Nasional {{ $period->translatedFormat('F Y') }}</h2><p>Data tersimpan ditampilkan sebagai tabel. Gunakan tombol Edit untuk membuka form perubahan.</p></div><span class="data-count">{{ number_format($indicators->count(), 0, ',', '.') }} data</span></div>
    <div class="table-wrap quality-data-table-wrap"><table class="quality-data-table"><thead><tr><th>No.</th><th>Periode</th><th>Kode</th><th>Nama Indikator</th><th>Numerator</th><th>Denominator</th><th>Capaian</th><th>Target</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
    @forelse($indicators as $indicator)
        <tr><td>{{ $loop->iteration }}</td><td>{{ $indicator->period->translatedFormat('M Y') }}</td><td><strong>{{ $indicator->code }}</strong></td><td>{{ $indicator->name }}</td><td>{{ number_format($indicator->numerator, 0, ',', '.') }}</td><td>{{ number_format($indicator->denominator, 0, ',', '.') }}</td><td><span class="quality-scale-badge">{{ number_format($indicator->achievement, 2, ',', '.') }}%</span></td><td>{{ $indicator->target_direction === 'maximum' ? '≤' : '≥' }} {{ number_format((float) $indicator->target, 2, ',', '.') }}%</td><td><span class="patient-status {{ $indicator->target_met ? 'success' : 'pending' }}">{{ $indicator->target_met ? 'Tercapai' : 'Belum' }}</span></td><td><div class="quality-table-actions"><button class="button secondary" type="button" data-modal-open="edit-imn-{{ $indicator->id }}">Edit</button><form method="POST" action="{{ route('quality-indicators.destroy', $indicator) }}">@csrf @method('DELETE')<button class="button danger" type="submit">Hapus</button></form></div></td></tr>
    @empty<tr><td colspan="10" class="empty">Belum ada Indikator Mutu Nasional untuk {{ $period->translatedFormat('F Y') }}.</td></tr>@endforelse
    </tbody></table></div>
</section>
@foreach($indicators as $indicator)
<dialog id="edit-imn-{{ $indicator->id }}" class="app-modal quality-edit-modal"><div class="modal-card"><div class="modal-head"><div><span class="eyebrow">EDIT DATA</span><h2>{{ $indicator->code }} · {{ $indicator->name }}</h2></div><button type="button" data-modal-close aria-label="Tutup">×</button></div><div class="modal-body">
    <form class="imn-form imn-form-vertical compact" method="POST" action="{{ route('quality-indicators.update', $indicator) }}">@csrf @method('PUT')
        <label><span>1. Periode</span><input type="month" name="period" value="{{ $indicator->period->format('Y-m') }}" required></label><label><span>2. Kode Indikator</span><input type="text" name="code" value="{{ $indicator->code }}" maxlength="50" required></label><label><span>3. Nama Indikator</span><input type="text" name="name" value="{{ $indicator->name }}" maxlength="255" required></label><label><span>4. Numerator</span><input type="number" name="numerator" value="{{ $indicator->numerator }}" min="0" required></label><label><span>5. Denominator</span><input type="number" name="denominator" value="{{ $indicator->denominator }}" min="1" required></label><label><span>6. Target (%)</span><input type="number" name="target" value="{{ $indicator->target }}" min="0" max="100" step="0.01" required></label><label><span>7. Arah Target</span><select name="target_direction"><option value="minimum" @selected($indicator->target_direction === 'minimum')>Minimal — capaian harus sama atau lebih besar</option><option value="maximum" @selected($indicator->target_direction === 'maximum')>Maksimal — capaian harus sama atau lebih kecil</option></select></label><label><span>8. Catatan</span><textarea name="notes" maxlength="2000" rows="4">{{ $indicator->notes }}</textarea></label><div class="imn-form-actions"><button class="button primary" type="submit">Simpan Perubahan</button></div>
    </form>
</div></div></dialog>
@endforeach
@endsection
