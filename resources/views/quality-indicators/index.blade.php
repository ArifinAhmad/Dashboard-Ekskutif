@extends('layouts.app')
@section('title', 'Indikator Mutu Nasional')
@section('content')
<div data-quality-management-vue-root><div class="vue-mount-fallback"><strong>Memuat Indikator Mutu Nasional...</strong></div></div>
<script type="application/json" data-quality-management-initial-state>@json($qualityManagementState, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)</script>
@endsection
