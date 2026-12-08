@extends('layouts.app')
@section('title', 'Unit Pengelolaan Pengaduan')
@section('content')
<div data-upp-vue-root><div class="vue-mount-fallback"><strong>Memuat FORM INPUT DATA UPP...</strong></div></div>
<script type="application/json" data-upp-initial-state>@json($uppInitialState, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)</script>
@endsection
