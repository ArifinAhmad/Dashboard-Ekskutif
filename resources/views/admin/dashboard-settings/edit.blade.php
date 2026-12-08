@extends('layouts.app')
@section('title', 'Pengaturan Dashboard')
@section('content')
<div data-admin-dashboard-settings-vue-root><div class="vue-mount-fallback"><strong>Memuat Pengaturan Dashboard...</strong></div></div>
<script type="application/json" data-admin-dashboard-settings-initial-state>@json($dashboardSettingsInitialState, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)</script>
@endsection
