@extends('layouts.app')
@section('title', 'Survei Persepsi Kualitas Pelayanan')
@section('content')
<div data-quality-management-vue-root><div class="vue-mount-fallback"><strong>Memuat Survei Persepsi Kualitas Pelayanan...</strong></div></div>
<script type="application/json" data-quality-management-initial-state>@json($qualityManagementState, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)</script>
@endsection
