@extends('layouts.app')
@section('title', 'Branding Aplikasi')
@section('content')
<div data-admin-branding-vue-root><div class="vue-mount-fallback"><strong>Memuat Branding Aplikasi...</strong></div></div>
<script type="application/json" data-admin-branding-initial-state>@json($brandingInitialState, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)</script>
@endsection
