<section class="panel quality-data-table-panel">
    <div class="panel-head"><div><span class="eyebrow">DAFTAR DATA</span><h2>{{ $tableTitle }}</h2><p>Data tersimpan ditampilkan sebagai tabel. Gunakan tombol Edit untuk membuka form perubahan.</p></div><span class="data-count">{{ number_format($surveys->count(), 0, ',', '.') }} data</span></div>
    <div class="table-wrap quality-data-table-wrap">
        <table class="quality-data-table">
            <thead><tr><th>No.</th><th>Tahun</th><th>Periode</th><th>Capaian (100)</th><th>Skala 4</th><th>Responden</th><th>Aksi</th></tr></thead>
            <tbody>
            @forelse($surveys as $survey)
                <tr><td>{{ $loop->iteration }}</td><td>{{ $survey->year }}</td><td><strong>{{ $survey->period_label }}</strong></td><td>{{ number_format((float) $survey->achievement_100, 2, ',', '.') }}</td><td><span class="quality-scale-badge">{{ number_format($survey->achievement_4, 2, ',', '.') }}</span></td><td>{{ number_format($survey->respondents, 0, ',', '.') }}</td><td><div class="quality-table-actions"><button class="button secondary" type="button" data-modal-open="{{ $modalPrefix }}-{{ $survey->id }}">Edit</button><form method="POST" action="{{ route($routePrefix.'.destroy', $survey) }}">@csrf @method('DELETE')<button class="button danger" type="submit">Hapus</button></form></div></td></tr>
            @empty
                <tr><td colspan="7" class="empty">{{ $emptyMessage }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>
@foreach($surveys as $survey)
<dialog id="{{ $modalPrefix }}-{{ $survey->id }}" class="app-modal quality-edit-modal">
    <div class="modal-card"><div class="modal-head"><div><span class="eyebrow">EDIT DATA</span><h2>{{ $tableTitle }} · {{ $survey->period_label }}</h2></div><button type="button" data-modal-close aria-label="Tutup">×</button></div>
    <div class="modal-body"><form class="imn-form imn-form-vertical compact" method="POST" action="{{ route($routePrefix.'.update', $survey) }}" data-scale-form>@csrf @method('PUT')
        <label><span>1. Tahun</span><input type="number" name="year" value="{{ $survey->year }}" min="2000" max="2100" required></label>
        <label><span>2. Periode</span><select name="quarter" required><option value="1" @selected($survey->quarter === 1)>Triwulan I</option><option value="2" @selected($survey->quarter === 2)>Triwulan II</option><option value="3" @selected($survey->quarter === 3)>Triwulan III</option><option value="4" @selected($survey->quarter === 4)>Triwulan IV</option></select></label>
        <label><span>3. Capaian (100)</span><input type="number" name="achievement_100" value="{{ $survey->achievement_100 }}" min="0" max="100" step="0.01" required data-scale-source></label>
        <label><span>4. Capaian (Skala 4)</span><input type="text" value="{{ number_format($survey->achievement_4, 2, ',', '.') }}" readonly data-scale-result></label>
        <label><span>5. Jumlah Responden</span><input type="number" name="respondents" value="{{ $survey->respondents }}" min="0" max="10000000" required></label>
        <div class="imn-form-actions"><button class="button primary" type="submit">Simpan Perubahan</button></div>
    </form></div></div>
</dialog>
@endforeach
