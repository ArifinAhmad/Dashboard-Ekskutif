@extends('layouts.app')
@section('title', $title)
@section('content')
<div data-innovation-management-vue-root><div class="vue-mount-fallback"><strong>Memuat {{ $title }}...</strong></div></div>
<script type="application/json" data-innovation-management-initial-state>@json($innovationState, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)</script>
@endsection
