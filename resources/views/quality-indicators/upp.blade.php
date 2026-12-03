@extends('layouts.app')
@section('title', 'Unit Pengelolaan Pengaduan')
@section('content')
<div class="page-heading"><div><span class="eyebrow">INPUT MUTU</span><h1>FORM INPUT DATA UPP</h1><p>Kelola laporan Unit Pengelolaan Pengaduan dengan Vue 3, kalkulasi reaktif, dan penyimpanan tanpa reload halaman.</p></div><span class="status ok">Tahun {{ $year }}</span></div>
<div data-upp-vue-root></div>
<script type="application/json" data-upp-initial-state>@json($uppInitialState, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)</script>
@endsection
