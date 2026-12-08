@extends('layouts.app')
@section('title', 'Pengguna & Role')
@section('content')
<div data-admin-access-vue-root><div class="vue-mount-fallback"><strong>Memuat Pengguna & Role...</strong></div></div>
<script type="application/json" data-admin-access-initial-state>@json($accessInitialState, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)</script>
@endsection
