@extends('layouts.app')
@section('title', 'Dashboard Penunjang')
@section('content')
<div data-support-overview-vue-root><div class="vue-mount-fallback"><strong>Memuat Dashboard Penunjang...</strong></div></div>
<script type="application/json" data-support-overview-initial-state>@json($supportInitialState, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)</script>
@endsection
